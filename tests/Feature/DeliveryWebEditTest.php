<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Receiving page edits a delivery through the same rules as the Android app (see Api\V1\DeliveryEditTest). */
class DeliveryWebEditTest extends TestCase
{
    use RefreshDatabase;

    private string $lot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lot = app(DocumentStore::class)->add('lots', [
            'date' => '2026-11-02', 'code' => 'L1102-1', 'animal' => 'goat', 'supplier' => 'Kajiado Farm', 'count' => 1,
            'liveKg' => 30, 'cost' => 9000, 'weights' => [30], 'tags' => ['G1'], 'genders' => ['M'], 'conds' => ['fit'], 'at' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function edit(): array
    {
        return ['date' => '2026-11-01', 'supplier' => 'Narok Ranch', 'cost' => 12000, 'animals' => [
            ['idx' => 0, 'tag' => 'G1', 'weight' => 31, 'gender' => 'F', 'condition' => 'fit'],
            ['tag' => 'G2', 'weight' => 25, 'gender' => 'M', 'condition' => 'sick'],
        ]];
    }

    public function test_a_manager_signed_in_on_the_web_can_edit_a_delivery(): void
    {
        $this->actingAs(User::factory()->role('b-manager')->create())
            ->putJson("/api/deliveries/{$this->lot}", $this->edit())
            ->assertOk()->assertJsonPath('count', 2)->assertJsonPath('liveKg', 56)->assertJsonPath('supplier', 'Narok Ranch')
            ->assertJsonPath('animals.1.tag', 'G2')->assertJsonPath('animals.1.condition', 'sick');
    }

    public function test_a_contributor_cannot_edit_a_delivery(): void
    {
        $this->actingAs(User::factory()->create())
            ->putJson("/api/deliveries/{$this->lot}", $this->edit())
            ->assertForbidden();
    }

    public function test_signed_out_people_cannot_edit_a_delivery(): void
    {
        $this->putJson("/api/deliveries/{$this->lot}", $this->edit())->assertUnauthorized();
    }
}
