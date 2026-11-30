<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlaughterFeesTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $room;

    private string $lot;

    /** @var array{owner: string, slaughterer: string, vet: string} */
    private array $who;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $this->store->update('animals', 'goat', ['feeOwner' => 200, 'feeSlaughter' => 150, 'feeVet' => 50]);
        $this->store->update('animals', 'cow', ['feeOwner' => 1000, 'feeSlaughter' => 800, 'feeVet' => 0]);
        $this->room = $this->store->add('coldrooms', ['name' => 'Room A', 'at' => 1]);
        $this->lot = $this->store->add('lots', ['animal' => 'goat', 'date' => '2026-11-02', 'code' => 'L1102-1', 'count' => 3,
            'weights' => [30, 30, 30], 'tags' => ['G1', 'G2', 'G3'], 'conds' => ['fit', 'fit', 'fit'], 'at' => 1]);
        $this->who = [
            'owner' => $this->store->add('providers', ['name' => 'Mzee Juma', 'role' => 'owner', 'active' => true, 'at' => 1]),
            'slaughterer' => $this->store->add('providers', ['name' => 'Otieno', 'role' => 'slaughter', 'active' => true, 'at' => 1]),
            'vet' => $this->store->add('providers', ['name' => 'Dr Achieng', 'role' => 'vet', 'active' => true, 'at' => 1]),
        ];
        // A manager: editing slaughters and undoing payments need the edit-and-remove right.
        Sanctum::actingAs(User::factory()->role('b-manager')->create());
    }

    private function slaughter(int $idx, array $extra = []): string
    {
        return $this->postJson('/api/v1/slaughters', [
            'date' => '2026-11-03', 'lot' => $this->lot, 'idx' => $idx, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room,
            ...$this->who, ...$extra,
        ])->assertCreated()->json('id');
    }

    /** @return array<string, array{amount: float, provider: ?string, paid: bool}> */
    private function feesOf(string $slaughterId): array
    {
        return DB::table('slaughter_fees')->where('slaughter_id', $slaughterId)->get()
            ->mapWithKeys(fn ($f) => [$f->kind => ['amount' => (float) $f->amount, 'provider' => $f->provider_id, 'paid' => $f->payment_id !== null]])->all();
    }

    public function test_recording_a_slaughter_creates_its_three_fees_at_the_animal_type_rates(): void
    {
        $id = $this->slaughter(0);

        $this->assertSame([
            'owner' => ['amount' => 200.0, 'provider' => $this->who['owner'], 'paid' => false],
            'slaughter' => ['amount' => 150.0, 'provider' => $this->who['slaughterer'], 'paid' => false],
            'vet' => ['amount' => 50.0, 'provider' => $this->who['vet'], 'paid' => false],
        ], $this->feesOf($id));
    }

    public function test_condemned_animals_are_charged_too(): void
    {
        $id = $this->slaughter(0, ['condemned' => true]);

        $this->assertCount(3, $this->feesOf($id));
    }

    public function test_the_web_page_route_creates_fees_and_a_fee_with_no_rate_is_skipped(): void
    {
        $cowLot = $this->store->add('lots', ['animal' => 'cow', 'date' => '2026-11-02', 'code' => 'L1102-2', 'count' => 1, 'weights' => [400], 'at' => 1]);

        $id = $this->postJson('/api/v1/db/slaughters', ['animal' => 'cow', 'date' => '2026-11-03', 'lot' => $cowLot, 'idx' => 0,
            'carcassKg' => 220, 'cr' => $this->room, 'owner' => $this->who['owner'], 'slaughterer' => $this->who['slaughterer'], 'at' => 2])
            ->assertCreated()->json('id');

        $this->assertSame(['owner', 'slaughter'], array_keys($this->feesOf($id)));
    }

    public function test_rates_are_kept_from_the_day_of_slaughter(): void
    {
        $id = $this->slaughter(0);
        $this->store->update('animals', 'goat', ['feeOwner' => 999]);

        $this->assertSame(200.0, $this->feesOf($id)['owner']['amount']);
    }

    public function test_slaughters_recorded_before_fees_existed_get_none_when_edited(): void
    {
        // Inserted directly, as records from before slaughter fees are.
        $this->store->table('slaughters')->insert(['id' => 'old1', 'date' => '2026-10-01', 'lot_id' => $this->lot, 'goat_index' => 2, 'animal' => 'goat']);

        $this->patchJson('/api/v1/db/slaughters/old1', ['carcassKg' => 14])->assertOk();

        $this->assertSame([], $this->feesOf('old1'));
    }

    public function test_editing_a_slaughter_moves_its_unpaid_fees_to_the_new_provider_and_date(): void
    {
        $other = $this->store->add('providers', ['name' => 'Kamau', 'role' => 'slaughter', 'active' => true, 'at' => 1]);
        $id = $this->slaughter(0);

        $this->patchJson("/api/v1/db/slaughters/{$id}", ['slaughterer' => $other, 'date' => '2026-11-04'])->assertOk();

        $this->assertSame($other, $this->feesOf($id)['slaughter']['provider']);
        $this->assertDatabaseHas('slaughter_fees', ['slaughter_id' => $id, 'kind' => 'vet', 'date' => '2026-11-04']);
    }

    public function test_paying_a_provider_settles_the_chosen_fees_and_can_be_undone(): void
    {
        $a = $this->slaughter(0);
        $b = $this->slaughter(1);
        $vetFees = DB::table('slaughter_fees')->where('kind', 'vet')->pluck('id')->all();

        $payment = $this->postJson('/api/v1/fees/pay', ['provider' => $this->who['vet'], 'fees' => $vetFees, 'date' => '2026-11-05', 'method' => 'Mobile money', 'note' => 'Week 45'])
            ->assertCreated()->json('id');

        $this->assertDatabaseHas('fee_payments', ['id' => $payment, 'amount' => 100, 'provider_id' => $this->who['vet']]);
        $this->assertTrue($this->feesOf($a)['vet']['paid']);
        $this->assertFalse($this->feesOf($b)['owner']['paid']);

        $this->deleteJson("/api/v1/fees/payments/{$payment}")->assertOk();
        $this->assertFalse($this->feesOf($a)['vet']['paid']);
        $this->assertDatabaseCount('fee_payments', 0);
    }

    public function test_a_payment_cannot_include_another_providers_fees_or_paid_fees(): void
    {
        $this->slaughter(0);
        $vet = DB::table('slaughter_fees')->where('kind', 'vet')->value('id');
        $owner = DB::table('slaughter_fees')->where('kind', 'owner')->value('id');
        $body = ['provider' => $this->who['vet'], 'date' => '2026-11-05', 'method' => 'Cash'];

        $this->postJson('/api/v1/fees/pay', [...$body, 'fees' => [$vet, $owner]])->assertConflict();
        $this->postJson('/api/v1/fees/pay', [...$body, 'fees' => [$vet]])->assertCreated();
        $this->postJson('/api/v1/fees/pay', [...$body, 'fees' => [$vet]])->assertConflict();
    }

    public function test_a_slaughter_with_paid_fees_cannot_be_removed_but_unpaid_fees_go_with_it(): void
    {
        $a = $this->slaughter(0);
        $b = $this->slaughter(1);
        $fee = DB::table('slaughter_fees')->where('slaughter_id', $a)->where('kind', 'vet')->value('id');
        $this->postJson('/api/v1/fees/pay', ['provider' => $this->who['vet'], 'fees' => [$fee], 'date' => '2026-11-05', 'method' => 'Cash'])->assertCreated();
        Sanctum::actingAs(User::factory()->role('b-manager')->create());

        $this->deleteJson("/api/v1/db/slaughters/{$a}")->assertStatus(400);
        $this->deleteJson("/api/v1/db/slaughters/{$b}")->assertOk();
        $this->assertSame([], $this->feesOf($b));
    }

    public function test_fees_and_fee_payments_cannot_be_written_directly(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->postJson('/api/v1/db/slfees', ['amount' => 1, 'kind' => 'vet', 'at' => 1])->assertForbidden();
        $this->postJson('/api/v1/db/feepays', ['amount' => 1, 'at' => 1])->assertForbidden();
    }

    public function test_the_app_must_choose_a_provider_for_each_fee_charged(): void
    {
        $this->postJson('/api/v1/slaughters', ['lot' => $this->lot, 'idx' => 0, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room,
            'owner' => $this->who['owner'], 'slaughterer' => $this->who['slaughterer']])
            ->assertUnprocessable()->assertJsonPath('message', 'Choose the vet.');
        $this->postJson('/api/v1/slaughters', ['lot' => $this->lot, 'idx' => 0, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room,
            ...$this->who, 'vet' => $this->who['owner']])
            ->assertUnprocessable()->assertJsonPath('message', 'Choose the vet.');
    }

    public function test_lookups_offer_providers_rates_and_the_last_providers_used(): void
    {
        $this->slaughter(0);

        $this->getJson('/api/v1/lookups')
            ->assertJsonPath('animals.0.fees.owner', 200)
            ->assertJsonPath('lastProviders.vet', $this->who['vet'])
            ->assertJsonCount(3, 'providers');
    }

    public function test_the_app_gets_what_each_provider_is_owed_with_their_unpaid_fees(): void
    {
        $this->slaughter(0);
        $this->slaughter(1, ['date' => '2026-11-04']);
        $vetFee = DB::table('slaughter_fees')->where('kind', 'vet')->orderBy('date')->value('id');
        $this->postJson('/api/v1/fees/pay', ['provider' => $this->who['vet'], 'fees' => [$vetFee], 'date' => '2026-11-05', 'method' => 'Cash'])->assertCreated();

        $res = $this->getJson('/api/v1/fees')->assertOk()->assertJsonPath('owed', 750)->assertJsonCount(1, 'payments');
        $byName = collect($res->json('providers'))->keyBy('name');
        $this->assertSame(400, $byName['Mzee Juma']['owed']);
        $this->assertSame(['G1', 'G2'], array_column($byName['Mzee Juma']['fees'], 'tag'));
        $this->assertSame(50, $byName['Dr Achieng']['owed']);
        $this->assertSame(50, $byName['Dr Achieng']['paid']);
    }

    public function test_the_fees_summary_needs_the_expenses_page(): void
    {
        Sanctum::actingAs(User::factory()->role('b-none')->create());

        $this->getJson('/api/v1/fees')->assertForbidden();
    }

    public function test_only_people_with_expenses_rights_can_pay(): void
    {
        $this->slaughter(0);
        $fee = DB::table('slaughter_fees')->where('kind', 'vet')->value('id');
        Sanctum::actingAs(User::factory()->role('b-viewer')->create());

        $this->postJson('/api/v1/fees/pay', ['provider' => $this->who['vet'], 'fees' => [$fee], 'date' => '2026-11-05', 'method' => 'Cash'])->assertForbidden();
    }
}
