<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeliveryEditTest extends TestCase
{
    use RefreshDatabase;

    private DocumentStore $store;

    private string $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = app(DocumentStore::class);
        $this->room = $this->store->add('coldrooms', ['name' => 'Room A', 'at' => 1]);
        // Editing needs the edit-and-remove right, as on the web.
        Sanctum::actingAs(User::factory()->role('b-manager')->create());
    }

    /** @return array<string, mixed> */
    private function animal(string $tag, array $extra = []): array
    {
        return ['tag' => $tag, 'weight' => 30, 'gender' => 'M', 'condition' => 'fit', ...$extra];
    }

    private function receive(array $tags): array
    {
        return $this->postJson('/api/v1/deliveries', ['date' => '2026-11-02', 'animal' => 'goat', 'supplier' => 'Kajiado Farm', 'cost' => 9000,
            'animals' => array_map(fn ($t) => $this->animal($t), $tags)])->assertCreated()->json();
    }

    private function slaughter(string $lot, int $idx): void
    {
        $this->postJson('/api/v1/slaughters', ['date' => '2026-11-03', 'lot' => $lot, 'idx' => $idx, 'carcassKg' => 15, 'tripeKg' => 3, 'coldRoom' => $this->room])->assertCreated();
    }

    public function test_the_days_deliveries_show_each_animal_and_what_became_of_it(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $this->slaughter($lot['id'], 1);

        $this->getJson('/api/v1/deliveries?date=2026-11-02')->assertOk()
            ->assertJsonPath('0.animals.0.tag', 'G1')->assertJsonPath('0.animals.0.status', 'waiting')
            ->assertJsonPath('0.animals.1.status', 'slaughtered')->assertJsonPath('0.animals.1.slaughterDate', '2026-11-03')
            ->assertJsonPath('0.animals.1.carcassKg', 15);
    }

    public function test_a_delivery_and_its_animals_can_be_edited_and_animals_added(): void
    {
        $lot = $this->receive(['G1', 'G2']);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-01', 'supplier' => 'Narok Ranch', 'cost' => 12000, 'animals' => [
            ['idx' => 0, ...$this->animal('G1', ['weight' => 31, 'gender' => 'F'])],
            ['idx' => 1, ...$this->animal('G2b', ['condition' => 'sick'])],
            $this->animal('G3', ['weight' => 25]),
        ]])->assertOk()->assertJsonPath('count', 3)->assertJsonPath('liveKg', 86)->assertJsonPath('supplier', 'Narok Ranch')
            ->assertJsonPath('animals.1.tag', 'G2b')->assertJsonPath('animals.1.condition', 'sick')->assertJsonPath('animals.2.tag', 'G3');

        $this->assertDatabaseHas('suppliers', ['name' => 'Narok Ranch']);
        $this->assertSame('L1102-1', $this->store->find('lots', $lot['id'])['code']);
    }

    public function test_removing_an_animal_moves_the_slaughter_records_of_the_animals_after_it(): void
    {
        $lot = $this->receive(['G1', 'G2', 'G3']);
        $this->slaughter($lot['id'], 2);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [
            ['idx' => 0, ...$this->animal('G1')],
            ['idx' => 2, ...$this->animal('G3')],
        ]])->assertOk()->assertJsonPath('count', 2)->assertJsonPath('animals.1.tag', 'G3')->assertJsonPath('animals.1.status', 'slaughtered');

        $this->assertSame(1, (int) DB::table('slaughters')->where('lot_id', $lot['id'])->value('goat_index'));
        $this->getJson('/api/v1/slaughters/animals')->assertJsonCount(1)->assertJsonPath('0.tag', 'G1');
    }

    public function test_a_slaughtered_animal_cannot_be_removed_and_keeps_its_recorded_tag_and_weight(): void
    {
        $lot = $this->receive(['G1', 'G2']);
        $this->slaughter($lot['id'], 0);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [['idx' => 1, ...$this->animal('G2')]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Animal G1 was already slaughtered, so it cannot be removed.');

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [
            ['idx' => 0, ...$this->animal('CHANGED', ['weight' => 99])], ['idx' => 1, ...$this->animal('G2')],
        ]])->assertOk()->assertJsonPath('animals.0.tag', 'G1')->assertJsonPath('animals.0.weight', 30);
    }

    public function test_tags_stay_unique_across_deliveries(): void
    {
        $this->receive(['G1']);
        $lot = $this->receive(['G2']);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'Kajiado Farm', 'animals' => [['idx' => 0, ...$this->animal('g1')]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Tag g1 is already used by another animal. Tags must be unique.');
    }

    public function test_editing_needs_the_edit_and_remove_right(): void
    {
        $lot = $this->receive(['G1']);
        Sanctum::actingAs(User::factory()->create()); // contributor: can add, cannot edit

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'X', 'animals' => [['idx' => 0, ...$this->animal('G1')]]])->assertForbidden();
    }

    public function test_a_delivery_cannot_be_edited_while_one_of_its_animals_is_being_recorded(): void
    {
        $lot = $this->receive(['G1']);
        $this->store->acquire('goatclaims', $lot['id'].'_0', 'phone-1', 15000);

        $this->putJson("/api/v1/deliveries/{$lot['id']}", ['date' => '2026-11-02', 'supplier' => 'X', 'animals' => [['idx' => 0, ...$this->animal('G1')]]])->assertConflict();
    }
}
