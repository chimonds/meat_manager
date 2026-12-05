<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Animals sold alive (sales of item "Live"): they leave the waiting animals and stay with their delivery. */
class LiveSaleTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $room;

    private string $rep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $this->room = $this->store->add('coldrooms', ['name' => 'Room A', 'at' => 1]);
        $this->rep = $this->store->add('reps', ['name' => 'Rep One', 'cr' => $this->room, 'at' => 1]);
        Sanctum::actingAs(User::factory()->role('b-manager')->create());
    }

    /** @return array<string, mixed> */
    private function animal(string $tag): array
    {
        return ['tag' => $tag, 'weight' => 30, 'gender' => 'M', 'condition' => 'fit'];
    }

    /** @return array<string, mixed> */
    private function receive(array $tags): array
    {
        return $this->postJson('/api/v1/deliveries', ['date' => '2026-11-02', 'animal' => 'goat', 'supplier' => 'Kajiado Farm', 'cost' => 9000,
            'animals' => array_map(fn ($t) => $this->animal($t), $tags)])->assertCreated()->json();
    }

    /** @param  list<int>  $positions */
    private function sellLive(string $lot, array $positions, float $agreed): string
    {
        return $this->store->add('sales', ['date' => '2026-11-04', 'cust' => '', 'rep' => '', 'cr' => '', 'animal' => 'goat', 'item' => 'Live',
            'qty' => count($positions), 'unit' => 'pcs', 'price' => $agreed / count($positions), 'total' => $agreed, 'paid' => $agreed,
            'lot' => $lot, 'idxs' => $positions, 'at' => 1]);
    }

    public function test_a_live_sale_keeps_its_delivery_and_animals(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $id = $this->sellLive($lot['id'], [1], 8000);

        $sale = $this->store->find('sales', $id);
        $this->assertSame($lot['id'], $sale['lot']);
        $this->assertSame([1], $sale['idxs']);
    }

    public function test_an_animal_sold_alive_is_shown_as_sold_and_cannot_be_slaughtered(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $this->sellLive($lot['id'], [1], 8000);

        $this->getJson('/api/v1/deliveries?date=2026-11-02')->assertOk()
            ->assertJsonPath('0.animals.0.status', 'waiting')
            ->assertJsonPath('0.animals.1.status', 'sold')->assertJsonPath('0.animals.1.slaughterDate', '2026-11-04');
        $this->getJson('/api/v1/slaughters/animals')->assertJsonCount(1)->assertJsonPath('0.tag', 'G1');
        $this->getJson('/api/v1/slaughters/animals?q=G2')->assertJsonPath('0.status', 'sold');

        $this->postJson('/api/v1/slaughters', ['date' => '2026-11-05', 'lot' => $lot['id'], 'idx' => 1, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room])
            ->assertStatus(422)->assertJsonPath('message', 'This animal was sold alive, so it cannot be slaughtered.');
        $this->assertDatabaseCount('slaughters', 0);
    }

    public function test_an_animal_sold_alive_cannot_be_removed_from_its_delivery(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $this->sellLive($lot['id'], [0], 8000);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [
            ['idx' => 1, ...$this->animal('G2')],
        ]])->assertStatus(422)->assertJsonPath('message', 'Animal G1 was sold alive, so it cannot be removed.');
    }

    public function test_removing_an_animal_moves_the_live_sales_of_the_animals_after_it(): void
    {
        $lot = $this->receive(['G1', 'G2', 'G3', 'G4']);
        $id = $this->sellLive($lot['id'], [2, 3], 15000);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [
            ['idx' => 0, ...$this->animal('G1')],
            ['idx' => 2, ...$this->animal('G3')],
            ['idx' => 3, ...$this->animal('G4')],
        ]])->assertOk()->assertJsonPath('count', 3)
            ->assertJsonPath('animals.1.tag', 'G3')->assertJsonPath('animals.1.status', 'sold')
            ->assertJsonPath('animals.2.tag', 'G4')->assertJsonPath('animals.2.status', 'sold');

        $this->assertSame([1, 2], $this->store->find('sales', $id)['idxs']);
    }

    public function test_the_app_sells_animals_alive_at_the_agreed_price(): void
    {
        $lot = $this->receive(['G1', 'G2', 'G3']);
        $customer = $this->store->add('customers', ['name' => 'Mama Njeri', 'climit' => null, 'at' => 1]);

        $this->postJson('/api/v1/sales', ['date' => '2026-11-04', 'customer' => $customer, 'rep' => $this->rep, 'animal' => 'goat', 'item' => 'Live',
            'lot' => $lot['id'], 'animals' => [2, 0], 'agreedPrice' => 17000, 'paid' => 5000])
            ->assertCreated()->assertJsonPath('item', 'Live')->assertJsonPath('qty', 2)->assertJsonPath('unit', 'pcs')
            ->assertJsonPath('total', 17000)->assertJsonPath('price', 8500)->assertJsonPath('paid', 5000)
            ->assertJsonPath('lot', $lot['id'])->assertJsonPath('idxs', [0, 2]);

        $this->getJson('/api/v1/sales/live-animals?animal=goat')->assertOk()->assertJsonCount(1)->assertJsonPath('0.tag', 'G2');
        $this->getJson('/api/v1/customers/'.$customer)->assertJsonPath('balance', 12000);
    }

    public function test_the_app_cannot_sell_an_animal_already_slaughtered_or_sold(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $this->postJson('/api/v1/slaughters', ['date' => '2026-11-03', 'lot' => $lot['id'], 'idx' => 0, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room])->assertCreated();
        $sale = ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Live', 'lot' => $lot['id'], 'agreedPrice' => 8000];

        $this->postJson('/api/v1/sales', [...$sale, 'animals' => [0]])
            ->assertStatus(409)->assertJsonPath('message', 'Animal G1 is no longer waiting: it was slaughtered or sold.');
        $this->postJson('/api/v1/sales', [...$sale, 'animals' => [1]])->assertCreated();
        $this->postJson('/api/v1/sales', [...$sale, 'animals' => [1]])->assertStatus(409);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_a_live_sale_needs_its_animals_and_the_agreed_price(): void
    {
        $lot = $this->receive(['G1']);
        $sale = ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Live', 'lot' => $lot['id'], 'animals' => [0], 'agreedPrice' => 8000];

        $this->postJson('/api/v1/sales', [...$sale, 'agreedPrice' => null])->assertUnprocessable()->assertJsonPath('message', 'Enter the price agreed with the buyer.');
        $this->postJson('/api/v1/sales', [...$sale, 'animals' => []])->assertUnprocessable()->assertJsonPath('message', 'Tick the animals sold.');
        $this->postJson('/api/v1/sales', [...$sale, 'animal' => 'sheep'])->assertUnprocessable();
        $this->postJson('/api/v1/sales', [...$sale, 'paid' => 100])->assertUnprocessable()
            ->assertJsonPath('message', 'Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_the_animals_for_sale_alive_cover_every_animal_type_unless_one_is_asked_for(): void
    {
        $this->receive(['G1']);
        $this->postJson('/api/v1/deliveries', ['date' => '2026-11-02', 'animal' => 'sheep', 'supplier' => 'Kajiado Farm', 'cost' => 5000,
            'animals' => [$this->animal('S1')]])->assertCreated();

        $this->getJson('/api/v1/sales/live-animals')->assertOk()->assertJsonCount(2);
        $this->getJson('/api/v1/sales/live-animals?animal=sheep')->assertOk()->assertJsonCount(1)->assertJsonPath('0.tag', 'S1');
    }
}
