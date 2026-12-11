<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\Access;
use App\Support\DocumentStore;
use App\Support\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FieldWorkTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $room;

    private string $rep;

    /** A role that may add on every page and sell with the walk-in price list. */
    private string $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $this->room = $this->store->add('coldrooms', ['name' => 'Room A', 'obC' => 50, 'obT' => 10, 'obH' => 5, 'at' => 1]);
        $this->rep = $this->store->add('reps', ['name' => 'Rep One', 'cr' => $this->room, 'at' => 1]);
        $walkIn = $this->store->add('pricelists', ['name' => 'Walk-in', 'prices' => ['goat' => ['Carcass' => 700, 'Head' => 300], 'cow' => ['Carcass' => 550]], 'at' => 1]);
        $this->store->set('settings', 'walkin', ['pl' => $walkIn]);
        $this->role = $this->store->add('roles', ['name' => 'Seller', 'perms' => array_fill_keys(Access::SECTIONS, 'add'), 'manage' => false, 'pls' => [$walkIn], 'at' => 1]);
        Sanctum::actingAs(User::factory()->role($this->role)->create());
    }

    /** @return array<string, mixed> */
    private function goat(string $tag, array $overrides = []): array
    {
        return ['tag' => $tag, 'weight' => 30, 'gender' => 'M', 'condition' => 'fit', ...$overrides];
    }

    private function receive(array $animals, string $date = '2026-11-02', string $animal = 'goat'): array
    {
        return $this->postJson('/api/v1/deliveries', ['date' => $date, 'animal' => $animal, 'supplier' => 'Kajiado Farm', 'cost' => 20000, 'animals' => $animals])
            ->assertCreated()->json();
    }

    public function test_receiving_a_delivery_numbers_the_lot_and_adds_the_supplier(): void
    {
        $this->receive([$this->goat('T1')]);
        $lot = $this->receive([$this->goat('T2', ['weight' => 25]), $this->goat('T3', ['gender' => 'F'])]);

        $this->assertSame('L1102-2', $lot['code']);
        $this->assertSame(2, $lot['count']);
        $this->assertSame(55, $lot['liveKg']);
        $this->assertSame(['M', 'F'], $lot['genders']);
        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_receiving_refuses_a_tag_already_used(): void
    {
        $this->receive([$this->goat('T1')]);

        $this->postJson('/api/v1/deliveries', ['animal' => 'sheep', 'supplier' => 'Kajiado Farm', 'animals' => [$this->goat('t1')]])
            ->assertUnprocessable()->assertJsonPath('message', 'Tag t1 is already used by another animal. Tags must be unique.');
    }

    public function test_receiving_refuses_a_date_in_the_future(): void
    {
        $this->postJson('/api/v1/deliveries', ['date' => now()->addDays(3)->toDateString(), 'animal' => 'goat', 'supplier' => 'X', 'animals' => [$this->goat('T1')]])
            ->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_slaughter_records_a_goat_once(): void
    {
        $lot = $this->receive([$this->goat('T1'), $this->goat('T2', ['condition' => 'sick'])]);
        $this->getJson('/api/v1/slaughters/animals')->assertOk()->assertJsonCount(1)->assertJsonPath('0.tag', 'T1')->assertJsonPath('0.animal', 'goat');

        $entry = ['date' => '2026-11-03', 'lot' => $lot['id'], 'idx' => 0, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room];
        $this->postJson('/api/v1/slaughters', $entry)->assertCreated()->assertJsonPath('tag', 'T1')->assertJsonPath('liveKg', 30)->assertJsonPath('animal', 'goat');

        $this->postJson('/api/v1/slaughters', $entry)->assertConflict();
        $this->getJson('/api/v1/slaughters/animals')->assertJsonCount(0);
        $this->getJson('/api/v1/slaughters/animals?q=t')->assertJsonPath('0.status', 'slaughtered')->assertJsonPath('1.status', 'sick');
    }

    public function test_slaughter_refuses_a_sick_goat_and_a_carcass_over_sixty_percent(): void
    {
        $lot = $this->receive([$this->goat('T1'), $this->goat('T2', ['condition' => 'sick'])]);

        $this->postJson('/api/v1/slaughters', ['lot' => $lot['id'], 'idx' => 1, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room])
            ->assertUnprocessable()->assertJsonPath('message', 'This animal is not cleared for slaughter.');
        $this->postJson('/api/v1/slaughters', ['lot' => $lot['id'], 'idx' => 0, 'carcassKg' => 19, 'tripeKg' => 3, 'coldRoom' => $this->room])
            ->assertUnprocessable()->assertJsonPath('message', 'Carcass weight cannot be more than 60% of the live weight (18.0 kg).');
    }

    public function test_a_condemned_goat_needs_no_weights_and_adds_no_stock(): void
    {
        $lot = $this->receive([$this->goat('T1')]);

        $this->postJson('/api/v1/slaughters', ['lot' => $lot['id'], 'idx' => 0, 'condemned' => true])->assertCreated();

        $this->getJson('/api/v1/lookups')->assertJsonPath('coldRooms.0.stock.goat.Head', 5)->assertJsonPath('coldRooms.0.stock.goat.Skin', 0);
    }

    public function test_each_goat_slaughtered_from_the_skins_start_day_puts_its_skin_in_the_cold_room_for_sale(): void
    {
        $walkIn = $this->store->add('pricelists', ['name' => 'Walk-in', 'prices' => ['goat' => ['Skin' => 150]], 'at' => 2]);
        $this->store->set('settings', 'walkin', ['pl' => $walkIn]);
        $this->store->update('roles', $this->role, ['pls' => [$walkIn]]);
        $this->store->update('coldrooms', $this->room, ['obS' => 1]);
        $lot = $this->receive([$this->goat('T1'), $this->goat('T2')]);
        $this->travelTo(Ledger::SKINS_FROM.' 12:00:00');
        foreach (['2026-11-03' => 0, Ledger::SKINS_FROM => 1] as $date => $idx) {
            $this->postJson('/api/v1/slaughters', ['date' => $date, 'lot' => $lot['id'], 'idx' => $idx, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room])->assertCreated();
        }

        $this->getJson('/api/v1/lookups')->assertJsonPath('coldRooms.0.stock.goat.Skin', 2)->assertJsonPath('coldRooms.0.stock.goat.Head', 7);

        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Skin', 'qty' => 3])
            ->assertUnprocessable()->assertJsonPath('message', 'Not enough stock. Only 2 pcs of goat skin left in Room A.');
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Skin', 'qty' => 2, 'unit' => 'kg'])
            ->assertCreated()->assertJsonPath('unit', 'pcs')->assertJsonPath('total', 300);

        $this->getJson('/api/v1/lookups')->assertJsonPath('coldRooms.0.stock.goat.Skin', 0);
    }

    public function test_a_walk_in_sale_uses_the_walk_in_price_and_is_paid_in_full(): void
    {
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 2.5])
            ->assertCreated()->assertJsonPath('price', 700)->assertJsonPath('total', 1750)->assertJsonPath('paid', 1750)
            ->assertJsonPath('unit', 'kg')->assertJsonPath('cr', $this->room);

        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'paid' => 100])
            ->assertUnprocessable()->assertJsonPath('message', 'Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.');
    }

    public function test_a_sale_cannot_take_more_than_the_cold_room_holds(): void
    {
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Head', 'qty' => 6])
            ->assertUnprocessable()->assertJsonPath('message', 'Not enough stock. Only 5 pcs of goat head left in Room A.');
    }

    public function test_a_sale_without_a_price_is_refused(): void
    {
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Skin', 'qty' => 1])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_argument');
    }

    public function test_a_credit_sale_respects_the_credit_limit_and_payments_reduce_the_balance(): void
    {
        $customer = $this->store->add('customers', ['name' => 'Mama Njeri', 'rep' => $this->rep, 'ob' => 500, 'climit' => 2000, 'at' => 1]);

        $this->postJson('/api/v1/sales', ['customer' => $customer, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 2, 'paid' => 0])->assertCreated();
        $this->postJson('/api/v1/sales', ['customer' => $customer, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'paid' => 0])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_argument');

        $this->postJson('/api/v1/payments', ['customer' => $customer, 'amount' => 900, 'method' => 'Mobile money'])
            ->assertCreated()->assertJsonPath('balanceAfter', 1000);
        $this->getJson("/api/v1/customers/{$customer}")->assertOk()->assertJsonPath('balance', 1000)->assertJsonCount(1, 'recentSales');
    }

    public function test_a_sale_to_a_new_customer_adds_the_customer(): void
    {
        $this->postJson('/api/v1/sales', ['newCustomer' => 'Hotel Baraka', 'rep' => $this->rep, 'animal' => 'goat', 'item' => 'Head', 'qty' => 2, 'paid' => 0])
            ->assertCreated();

        $this->assertDatabaseHas('customers', ['name' => 'Hotel Baraka']);
        $this->getJson('/api/v1/lookups')->assertJsonPath('customers.0.balance', 600);
    }

    public function test_adding_a_customer_refuses_a_duplicate_name(): void
    {
        $body = ['name' => 'Mama Njeri', 'rep' => $this->rep, 'openingBalance' => 0];
        $this->postJson('/api/v1/customers', $body)->assertCreated();

        $this->postJson('/api/v1/customers', [...$body, 'name' => 'mama njeri'])->assertUnprocessable();
    }

    public function test_the_checklist_can_be_ticked_and_unticked(): void
    {
        $item = $this->store->add('checkitems', ['name' => 'Wash floors', 'when' => 'Closing', 'at' => 1]);

        $this->putJson("/api/v1/checklist/2026-11-02/{$item}")->assertOk();
        $this->getJson('/api/v1/checklist?date=2026-11-02')->assertJsonPath('items.0.doneBy', auth()->user()->name);

        $this->deleteJson("/api/v1/checklist/2026-11-02/{$item}")->assertOk();
        $this->getJson('/api/v1/checklist?date=2026-11-02')->assertJsonPath('items.0.doneBy', null);
    }

    public function test_a_viewer_can_read_but_not_record(): void
    {
        Sanctum::actingAs(User::factory()->role('b-viewer')->create());

        $this->getJson('/api/v1/sales')->assertOk();
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1])->assertForbidden();
        $this->postJson('/api/v1/deliveries', ['animal' => 'goat', 'supplier' => 'X', 'animals' => [$this->goat('T9')]])->assertForbidden();
    }

    public function test_a_person_without_access_cannot_read_lookups(): void
    {
        Sanctum::actingAs(User::factory()->role('b-none')->create());

        $this->getJson('/api/v1/lookups')->assertForbidden();
        $this->getJson('/api/v1/checklist')->assertForbidden();
    }

    public function test_a_delivery_needs_a_known_animal_type(): void
    {
        $this->postJson('/api/v1/deliveries', ['animal' => 'camel', 'supplier' => 'X', 'animals' => [$this->goat('T1')]])
            ->assertUnprocessable()->assertJsonPath('message', 'Choose the animal type.');
    }

    public function test_slaughter_limits_come_from_the_animal_type(): void
    {
        $cow = $this->receive([$this->goat('C1', ['weight' => 400])], animal: 'cow');
        $goat = $this->receive([$this->goat('G1')]);

        $this->postJson('/api/v1/slaughters', ['lot' => $cow['id'], 'idx' => 0, 'carcassKg' => 250, 'tripeKg' => 25, 'coldRoom' => $this->room])
            ->assertCreated()->assertJsonPath('animal', 'cow');
        $this->postJson('/api/v1/slaughters', ['lot' => $goat['id'], 'idx' => 0, 'carcassKg' => 15, 'tripeKg' => 7, 'coldRoom' => $this->room])
            ->assertUnprocessable()->assertJsonPath('message', 'Tripe (Matumbo) weight must be between 0 and 6 kg.');
    }

    public function test_an_animal_under_its_types_minimum_live_weight_cannot_be_slaughtered(): void
    {
        $this->store->update('animals', 'goat', ['minLive' => 25]);
        $lot = $this->receive([$this->goat('G1', ['weight' => 20]), $this->goat('G2', ['weight' => 20])]);
        $entry = ['lot' => $lot['id'], 'idx' => 0, 'carcassKg' => 10, 'tripeKg' => 3, 'coldRoom' => $this->room];

        $this->getJson('/api/v1/lookups')->assertOk()->assertJsonPath('animals.0.minLive', 25);
        $this->postJson('/api/v1/slaughters', $entry)->assertUnprocessable()
            ->assertJsonPath('message', 'Goat must weigh at least 25 kg live to be slaughtered (this one is 20 kg).');
        $this->postJson('/api/v1/slaughters', ['lot' => $lot['id'], 'idx' => 1, 'condemned' => true])->assertUnprocessable();
        $this->postJson('/api/v1/slaughters', [...$entry, 'liveKg' => 26])->assertCreated();
        $this->assertSame(1, DB::table('slaughters')->count());
    }

    public function test_stock_and_prices_are_kept_per_animal_type(): void
    {
        $cow = $this->receive([$this->goat('C1', ['weight' => 400])], animal: 'cow');
        $this->postJson('/api/v1/slaughters', ['lot' => $cow['id'], 'idx' => 0, 'carcassKg' => 200, 'tripeKg' => 20, 'coldRoom' => $this->room])->assertCreated();

        $this->getJson('/api/v1/lookups')
            ->assertJsonPath('coldRooms.0.stock.cow.Carcass', 200)
            ->assertJsonPath('coldRooms.0.stock.goat.Carcass', 50)
            ->assertJsonPath('walkInPrices.cow.Carcass', 550)
            ->assertJsonPath('walkInPrices.sheep.Carcass', null);

        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'cow', 'item' => 'Carcass', 'qty' => 10])
            ->assertCreated()->assertJsonPath('price', 550)->assertJsonPath('animal', 'cow');
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 60])
            ->assertUnprocessable()->assertJsonPath('message', 'Not enough stock. Only 50 kg of goat carcass left in Room A.');
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'sheep', 'item' => 'Carcass', 'qty' => 1])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_argument');
    }

    public function test_records_saved_without_an_animal_type_are_goat(): void
    {
        $id = $this->store->add('lots', ['date' => '2026-11-02', 'code' => 'L1102-1', 'count' => 1, 'weights' => [30], 'at' => 1]);

        $this->assertSame('goat', $this->store->find('lots', $id)['animal']);
    }

    public function test_only_an_administrator_can_change_animal_types_and_one_in_use_cannot_be_removed(): void
    {
        $this->postJson('/api/v1/db/animals', ['name' => 'Camel', 'carcassPct' => 60, 'at' => 1])->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $camel = $this->postJson('/api/v1/db/animals', ['name' => 'Camel', 'carcassPct' => 58, 'tripeMax' => 30, 'at' => 1])->assertCreated()->json('id');
        $this->receive([$this->goat('S1')], animal: 'sheep');

        $this->deleteJson('/api/v1/db/animals/sheep')->assertStatus(400);
        $this->deleteJson('/api/v1/db/animals/goat')->assertStatus(400);
        $this->deleteJson("/api/v1/db/animals/{$camel}")->assertOk();
    }
}
