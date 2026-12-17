<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Customer insights from M-Pesa payments, for 1 to 20 December, with this history:
 *  - Alice first paid in November, then on 1 (twice), 5 and 10 December: a regular, not new.
 *  - Bob paid on 3 and 4 December, once written with a phone starting 0: new, two visits.
 *  - Carol paid every other day in early November and has not been back: a regular who stopped coming.
 *  - A Bonga points payment with no phone, a charge (nothing paid in) and a failed payment.
 */
class MpesaInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $alice = 'Merchant Payment from - 254700***001 ALICE ATIENO';
        $bob = 'Merchant Payment from - 254700***002 Bob Onyango';
        $carol = 'Merchant Payment from - 254700***003 carol chebet';
        $this->pay('A0', '2026-11-20 09:00:00', $alice, 500);
        $this->pay('A1', '2026-12-01 08:10:00', $alice, 100);
        $this->pay('A2', '2026-12-01 08:40:00', $alice, 50);
        $this->pay('A3', '2026-12-05 10:00:00', $alice, 200);
        $this->pay('A4', '2026-12-10 10:30:00', $alice, 250);
        $this->pay('B1', '2026-12-03 17:00:00', $bob, 300);
        $this->pay('B2', '2026-12-04 17:15:00', 'Merchant Payment from - 0700***002 BOB  ONYANGO', 300);
        $this->pay('C1', '2026-11-01 12:00:00', $carol, 100);
        $this->pay('C2', '2026-11-03 12:00:00', $carol, 100);
        $this->pay('C3', '2026-11-05 12:00:00', $carol, 100);
        $this->pay('G1', '2026-12-02 13:00:00', 'Business Buy Goods by 901670 - Bonga Everywhere Services via API REF x', 200);
        $this->pay('A3', '2026-12-05 10:00:00', 'Pay merchant Charge', 0, 4.4);
        $this->pay('F1', '2026-12-06 11:00:00', $bob, 999, 0, 'Failed');
    }

    private function pay(string $receipt, string $time, string $details, float $paidIn, float $withdrawn = 0, string $status = 'Completed'): void
    {
        DB::table('mpesa_transactions')->insert([
            'id' => DocumentStore::newId(), 'receipt_no' => $receipt, 'completion_time' => $time, 'details' => $details,
            'transaction_status' => $status, 'paid_in' => $paidIn, 'withdrawn' => $withdrawn, 'transaction_type' => 'Buy Goods', 'at' => 1,
        ]);
    }

    private function insights(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? User::factory()->create())->getJson('/api/mpesa/insights?from=2026-12-01&to=2026-12-20');
    }

    public function test_the_summary_counts_customers_visits_and_regulars(): void
    {
        $summary = $this->insights()->assertOk()->json('summary');

        $this->assertSame(7, $summary['payments']);
        $this->assertEquals(1400, $summary['takings']);
        $this->assertSame(2, $summary['customers'], 'Bob is one customer whichever way his phone is written; Bonga is not a customer.');
        $this->assertSame(1, $summary['newCustomers'], 'Alice first paid before the period.');
        $this->assertSame(5, $summary['visits'], 'Alice paying twice on 1 December is one visit.');
        $this->assertSame(1, $summary['regulars']);
        $this->assertEquals(0.5, $summary['regularShareOfTakings']);
        $this->assertEquals(200, $summary['regularSpendPerVisit']);
        $this->assertSame(1, $summary['otherPayments']);
        $this->assertEquals(200, $summary['otherTakings']);
    }

    public function test_customers_are_banded_by_how_often_they_came(): void
    {
        $bands = collect($this->insights()->json('frequency'))->keyBy('band');

        $this->assertSame(0, $bands['1 visit']['customers']);
        $this->assertSame(2, $bands['2–3 visits']['customers']);
        $this->assertEquals(1200, $bands['2–3 visits']['takings']);
        $this->assertEquals(240, $bands['2–3 visits']['spendPerVisit']);
    }

    public function test_regulars_are_ranked_by_visits_and_lapsed_regulars_are_found(): void
    {
        $response = $this->insights();

        $response->assertJsonPath('regulars.0.name', 'Alice Atieno')
            ->assertJsonPath('regulars.0.visits', 3)
            ->assertJsonPath('regulars.0.payments', 4)
            ->assertJsonPath('regulars.0.firstVisit', '2026-11-20')
            ->assertJsonPath('regulars.0.lastVisit', '2026-12-10')
            ->assertJsonPath('regulars.0.overdue', false)
            ->assertJsonPath('regulars.1.name', 'Bob Onyango');

        $response->assertJsonCount(1, 'lapsed')
            ->assertJsonPath('lapsed.0.name', 'Carol Chebet')
            ->assertJsonPath('lapsed.0.usualGap', 2)
            ->assertJsonPath('lapsed.0.daysSinceLast', 45);
    }

    public function test_busy_hours_and_days_are_counted_and_new_customers_dated(): void
    {
        $response = $this->insights();

        $hours = collect($response->json('hours'))->keyBy('hour');
        $this->assertSame(2, $hours[8]['payments']);
        $this->assertSame(2, $hours[17]['payments']);

        $days = collect($response->json('daily'))->keyBy('date');
        $this->assertCount(20, $days);
        $this->assertSame(0, $days['2026-12-01']['new']);
        $this->assertSame(1, $days['2026-12-03']['new']);
        $this->assertSame(1, $days['2026-12-01']['customers']);

        $tuesday = collect($response->json('weekdays'))->firstWhere('day', 'Tuesday');
        $this->assertSame(3, $tuesday['days'], '1, 8 and 15 December are Tuesdays.');
        $this->assertSame(2, $tuesday['payments']);
    }

    public function test_the_summary_line_gives_money_received_each_day_with_empty_days_as_zero(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/mpesa/daily?from=2026-12-01&to=2026-12-06')->assertOk()
            ->assertExactJson([
                ['date' => '2026-12-01', 'payments' => 2, 'amount' => 150],
                ['date' => '2026-12-02', 'payments' => 1, 'amount' => 200],
                ['date' => '2026-12-03', 'payments' => 1, 'amount' => 300],
                ['date' => '2026-12-04', 'payments' => 1, 'amount' => 300],
                ['date' => '2026-12-05', 'payments' => 1, 'amount' => 200],
                ['date' => '2026-12-06', 'payments' => 0, 'amount' => 0],
            ]);
    }

    public function test_without_dates_the_line_starts_at_the_first_payment(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/mpesa/daily?to=2026-11-02')->assertOk()
            ->assertJsonCount(2)->assertJsonPath('0.date', '2026-11-01')->assertJsonPath('0.amount', 100);
    }

    public function test_people_without_access_to_payments_cannot_see_insights(): void
    {
        $this->insights(User::factory()->role('b-none')->create())->assertForbidden();
        $this->actingAs(User::factory()->role('b-none')->create())->getJson('/api/mpesa/daily')->assertForbidden();
    }
}
