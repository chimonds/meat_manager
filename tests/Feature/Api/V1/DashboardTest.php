<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);

        // Three goats received today, two yesterday. Today one is slaughtered, one condemned and one sold alive.
        $today = $this->store->add('lots', ['date' => '2026-11-02', 'code' => 'L1', 'animal' => 'goat', 'count' => 3, 'weights' => [30, 31, 32], 'at' => 1]);
        $this->store->add('lots', ['date' => '2026-11-01', 'code' => 'L0', 'animal' => 'goat', 'count' => 2, 'weights' => [28, 29], 'at' => 1]);
        $this->store->add('slaughters', ['date' => '2026-11-02', 'lot' => $today, 'idx' => 0, 'carcassKg' => 15, 'at' => 1]);
        $this->store->add('slaughters', ['date' => '2026-11-02', 'lot' => $today, 'idx' => 1, 'condemned' => true, 'at' => 1]);

        $owes = $this->store->add('customers', ['name' => 'Owes', 'ob' => 500, 'at' => 1]);
        $paidAhead = $this->store->add('customers', ['name' => 'Paid ahead', 'ob' => -200, 'at' => 1]);
        $this->store->add('sales', ['date' => '2026-11-02', 'cust' => $owes, 'item' => 'Carcass', 'qty' => 2, 'total' => 1400, 'paid' => 400, 'at' => 1]);
        $this->store->add('sales', ['date' => '2026-11-02', 'cust' => '', 'item' => 'Live', 'qty' => 1, 'total' => 9000, 'paid' => 9000, 'lot' => $today, 'idxs' => [2], 'at' => 1]);
        $this->store->add('sales', ['date' => '2026-11-01', 'cust' => $owes, 'item' => 'Head', 'qty' => 1, 'total' => 300, 'paid' => 0, 'at' => 1]);
        $this->store->add('payments', ['date' => '2026-11-02', 'cust' => $owes, 'amount' => 250, 'at' => 1]);
        $this->store->add('payments', ['date' => '2026-11-02', 'cust' => $paidAhead, 'amount' => 100, 'at' => 1]);
    }

    public function test_the_dashboard_sums_the_working_date(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/dashboard?date=2026-11-02')->assertOk()->assertExactJson([
            'date' => '2026-11-02',
            'received' => 3,
            'slaughtered' => 2,
            'condemned' => 1,
            'waiting' => 2,
            'salesTotal' => 10400,
            'salesPaid' => 9400,
            'salesByDay' => [
                ['date' => '2026-10-27', 'total' => 0],
                ['date' => '2026-10-28', 'total' => 0],
                ['date' => '2026-10-29', 'total' => 0],
                ['date' => '2026-10-30', 'total' => 0],
                ['date' => '2026-10-31', 'total' => 0],
                ['date' => '2026-11-01', 'total' => 300],
                ['date' => '2026-11-02', 'total' => 10400],
            ],
            'payments' => 350,
            // Owes: 500 opening + 1000 + 300 unpaid sales - 250 paid. Paid ahead is not counted.
            'owed' => 1550,
        ]);
    }

    public function test_figures_from_pages_the_role_cannot_see_are_left_out(): void
    {
        $role = $this->store->add('roles', ['name' => 'Slaughter only', 'perms' => ['slau' => 'add'], 'manage' => false, 'at' => 1]);
        Sanctum::actingAs(User::factory()->role($role)->create());

        $this->getJson('/api/v1/dashboard?date=2026-11-02')->assertOk()
            ->assertJsonPath('slaughtered', 2)
            ->assertJsonPath('waiting', 2)
            ->assertJsonPath('received', null)
            ->assertJsonPath('salesTotal', null)
            ->assertJsonPath('salesByDay', null)
            ->assertJsonPath('payments', null)
            ->assertJsonPath('owed', null);
    }

    public function test_the_dashboard_needs_a_sign_in(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }
}
