<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** A customer can be switched off: nothing can be sold to them any more, but they can still pay. */
class InactiveCustomerTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $rep;

    private string $priceList;

    private string $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $room = $this->store->add('coldrooms', ['name' => 'Room A', 'obC' => 50, 'at' => 1]);
        $this->rep = $this->store->add('reps', ['name' => 'Rep One', 'cr' => $room, 'at' => 1]);
        $this->priceList = $this->store->add('pricelists', ['name' => 'Retail', 'prices' => ['goat' => ['Carcass' => 700]], 'at' => 1]);
        $this->customer = $this->store->add('customers', ['name' => 'Hotel Baraka', 'rep' => $this->rep, 'at' => 1]);
    }

    /** @return array<string, mixed> */
    private function webSale(array $overrides = []): array
    {
        return ['date' => '2026-11-02', 'cust' => $this->customer, 'rep' => $this->rep, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'unit' => 'kg', 'price' => 700, 'pl' => $this->priceList, 'total' => 700, 'paid' => 0, 'at' => 1, ...$overrides];
    }

    public function test_customers_are_active_until_switched_off(): void
    {
        $this->assertTrue($this->store->find('customers', $this->customer)['active']);

        $this->store->update('customers', $this->customer, ['active' => false]);

        $this->assertFalse($this->store->find('customers', $this->customer)['active']);
        $this->store->update('customers', $this->customer, ['phone' => '0700']);
        $this->assertFalse($this->store->find('customers', $this->customer)['active']);
    }

    public function test_the_app_cannot_sell_to_a_switched_off_customer_but_they_can_still_pay(): void
    {
        $this->store->update('customers', $this->customer, ['active' => false]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/lookups')->assertJsonPath('customers.0.active', false);
        $message = 'Hotel Baraka is switched off, so nothing can be sold to them. Switch them back on on the Customers page first.';
        $this->postJson('/api/v1/sales', ['customer' => $this->customer, 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'priceList' => $this->priceList])
            ->assertUnprocessable()->assertJsonPath('message', $message);
        $this->postJson('/api/v1/sales', ['newCustomer' => 'hotel baraka', 'animal' => 'goat', 'item' => 'Carcass', 'qty' => 1, 'priceList' => $this->priceList])
            ->assertUnprocessable()->assertJsonPath('message', $message);
        $this->assertDatabaseCount('sales', 0);

        $this->postJson('/api/v1/payments', ['customer' => $this->customer, 'amount' => 100, 'method' => 'Cash'])->assertCreated();
    }

    public function test_the_web_page_cannot_sell_to_a_switched_off_customer_but_may_edit_their_earlier_sales(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $earlier = $this->store->add('sales', $this->webSale());
        $other = $this->store->add('customers', ['name' => 'Mama Njeri', 'rep' => $this->rep, 'at' => 1]);
        $this->store->update('customers', $this->customer, ['active' => false]);

        $this->postJson('/api/db/sales', $this->webSale())->assertUnprocessable();
        $this->patchJson("/api/db/sales/{$earlier}", ['qty' => 2, 'total' => 1400])->assertOk();

        $moved = $this->store->add('sales', $this->webSale(['cust' => $other]));
        $this->patchJson("/api/db/sales/{$moved}", ['cust' => $this->customer])->assertUnprocessable();

        $this->patchJson("/api/db/customers/{$this->customer}", ['active' => true])->assertOk();
        $this->postJson('/api/db/sales', $this->webSale())->assertCreated();
    }
}
