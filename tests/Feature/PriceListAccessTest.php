<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Access;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A sale is priced from a price list chosen when it is recorded, and only from the lists the seller's role allows. */
class PriceListAccessTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $rep;

    private string $retail;

    private string $wholesale;

    private string $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $room = $this->store->add('coldrooms', ['name' => 'Room A', 'obC' => 50, 'obH' => 5, 'at' => 1]);
        $this->rep = $this->store->add('reps', ['name' => 'Rep One', 'cr' => $room, 'at' => 1]);
        $this->retail = $this->store->add('pricelists', ['name' => 'Retail', 'prices' => ['goat' => ['Carcass' => 700]], 'at' => 1]);
        $this->wholesale = $this->store->add('pricelists', ['name' => 'Wholesale', 'prices' => ['goat' => ['Carcass' => 600]], 'at' => 2]);
        $this->store->set('settings', 'walkin', ['pl' => $this->retail]);
        $this->seller = $this->store->add('roles', ['name' => 'Retail seller', 'perms' => array_fill_keys(Access::SECTIONS, 'add'), 'manage' => true, 'pls' => [$this->retail], 'at' => 1]);
    }

    private function sellerUser(): User
    {
        return User::factory()->role($this->seller)->create();
    }

    /** @return array<string, mixed> */
    private function webSale(array $overrides = []): array
    {
        return ['date' => '2026-11-02', 'cust' => '', 'rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'unit' => 'kg', 'price' => 700, 'total' => 700, 'paid' => 700, 'at' => 1, ...$overrides];
    }

    public function test_the_app_sells_with_the_price_list_chosen_and_records_it(): void
    {
        $this->store->update('roles', $this->seller, ['pls' => [$this->retail, $this->wholesale]]);
        Sanctum::actingAs($this->sellerUser());

        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 2, 'priceList' => $this->wholesale])
            ->assertCreated()->assertJsonPath('price', 600)->assertJsonPath('total', 1200)->assertJsonPath('pl', $this->wholesale);
    }

    public function test_the_app_refuses_a_price_list_the_role_does_not_have(): void
    {
        Sanctum::actingAs($this->sellerUser());
        $customer = $this->store->add('customers', ['name' => 'Hotel Baraka', 'rep' => $this->rep, 'pl' => $this->wholesale, 'at' => 1]);

        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'priceList' => $this->wholesale])
            ->assertForbidden()->assertJsonPath('message', 'Your role cannot sell with this price list.');
        // Without a choice the customer's own list is used, and the role must allow that one too.
        $this->postJson('/api/v1/sales', ['customer' => $customer, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1])
            ->assertForbidden();
        $this->postJson('/api/v1/sales', ['customer' => $customer, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'priceList' => $this->retail])
            ->assertCreated()->assertJsonPath('price', 700);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_built_in_roles_have_no_price_lists_and_administrators_have_all(): void
    {
        Sanctum::actingAs(User::factory()->role('b-manager')->create());
        $this->getJson('/api/v1/lookups')->assertOk()->assertJsonCount(0, 'priceLists');
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1])->assertForbidden();

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/lookups')->assertJsonCount(2, 'priceLists');
        $this->postJson('/api/v1/sales', ['rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'priceList' => $this->wholesale])
            ->assertCreated()->assertJsonPath('price', 600);
    }

    public function test_lookups_offer_only_the_price_lists_of_the_role(): void
    {
        Sanctum::actingAs($this->sellerUser());

        $this->getJson('/api/v1/lookups')->assertOk()
            ->assertJsonCount(1, 'priceLists')
            ->assertJsonPath('priceLists.0.id', $this->retail)
            ->assertJsonPath('priceLists.0.name', 'Retail')
            ->assertJsonPath('priceLists.0.prices.goat.Carcass', 700)
            ->assertJsonPath('walkInPriceList', $this->retail);
    }

    public function test_the_web_page_saves_a_sale_only_with_a_price_list_the_role_has(): void
    {
        $this->actingAs($this->sellerUser());

        $this->postJson('/api/db/sales', $this->webSale())
            ->assertUnprocessable()->assertJsonPath('message', 'Choose a price list.');
        $this->postJson('/api/db/sales', $this->webSale(['pl' => $this->wholesale]))->assertForbidden();
        $this->postJson('/api/db/sales', $this->webSale(['pl' => $this->retail]))->assertCreated();
        // Animals sold alive are at the price agreed with the buyer, not from a price list.
        $this->postJson('/api/db/sales', $this->webSale(['item' => 'Live', 'unit' => 'pcs']))->assertCreated();
    }

    public function test_editing_a_sale_on_the_web_page_may_keep_its_price_list_but_not_switch_to_one_the_role_lacks(): void
    {
        $this->actingAs($this->sellerUser());
        $old = $this->store->add('sales', $this->webSale());
        $other = $this->store->add('sales', $this->webSale(['pl' => $this->wholesale]));

        $this->patchJson("/api/db/sales/{$old}", ['qty' => 2, 'total' => 1400, 'paid' => 1400])->assertOk();
        $this->patchJson("/api/db/sales/{$other}", ['qty' => 2, 'total' => 1200, 'paid' => 1200, 'pl' => $this->wholesale])->assertOk();
        $this->patchJson("/api/db/sales/{$old}", ['pl' => $this->wholesale])->assertForbidden();
        $this->patchJson("/api/db/sales/{$other}", ['pl' => $this->retail, 'price' => 700])->assertOk();
    }

    public function test_the_role_keeps_its_price_lists(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->patchJson("/api/db/roles/{$this->seller}", ['pls' => [$this->wholesale]])->assertOk();

        $this->assertSame([$this->wholesale], Access::priceListIds(User::factory()->role($this->seller)->create()));
    }
}
