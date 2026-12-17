<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Each price list is marked as retail or wholesale. */
class PriceListKindTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
    }

    public function test_a_price_list_saved_as_wholesale_is_read_back_as_wholesale(): void
    {
        $id = $this->store->add('pricelists', ['name' => 'Hotels', 'kind' => 'wholesale', 'prices' => [], 'at' => 1]);

        $this->assertSame('wholesale', $this->store->find('pricelists', $id)['kind']);
    }

    public function test_a_price_list_saved_without_a_kind_is_retail(): void
    {
        $id = $this->store->add('pricelists', ['name' => 'Shop', 'prices' => [], 'at' => 1]);

        $this->assertSame('retail', $this->store->find('pricelists', $id)['kind']);
    }

    public function test_the_kind_can_be_changed(): void
    {
        $id = $this->store->add('pricelists', ['name' => 'Hotels', 'prices' => [], 'at' => 1]);

        $this->store->update('pricelists', $id, ['kind' => 'wholesale']);

        $this->assertSame('wholesale', DB::table('price_lists')->where('id', $id)->value('kind'));
    }

    public function test_a_kind_other_than_retail_or_wholesale_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        $this->store->add('pricelists', ['name' => 'Hotels', 'kind' => 'bulk', 'prices' => [], 'at' => 1]);
    }

    public function test_the_app_lookups_give_each_price_list_its_kind(): void
    {
        $id = $this->store->add('pricelists', ['name' => 'Hotels', 'kind' => 'wholesale', 'prices' => [], 'at' => 1]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/lookups')
            ->assertOk()
            ->assertJsonPath('priceLists.0.id', $id)
            ->assertJsonPath('priceLists.0.kind', 'wholesale');
    }
}
