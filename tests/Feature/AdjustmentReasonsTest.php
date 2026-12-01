<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdjustmentReasonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reasons_the_form_offered_before_are_in_place(): void
    {
        $this->actingAs(User::factory()->role('b-manager')->create())
            ->getJson('/api/db/adjreasons')->assertOk()
            ->assertJsonCount(5)
            ->assertJsonFragment(['name' => 'Waste', 'dir' => 'out', 'detail' => false, 'pos' => 1])
            ->assertJsonFragment(['name' => 'Found stock', 'dir' => 'in'])
            ->assertJsonFragment(['name' => 'Other', 'dir' => 'both', 'detail' => true]);
    }

    public function test_an_administrator_can_add_change_and_remove_reasons(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $id = $this->postJson('/api/db/adjreasons', ['name' => 'Spoiled in transport', 'dir' => 'out', 'detail' => true, 'pos' => 6, 'at' => 1])
            ->assertCreated()->json('id');
        $this->patchJson("/api/db/adjreasons/{$id}", ['dir' => 'both'])->assertOk();
        $this->getJson("/api/db/adjreasons/{$id}")->assertJsonPath('data.dir', 'both')->assertJsonPath('data.detail', true);

        $this->deleteJson('/api/db/adjreasons/takehome')->assertSuccessful();
        $this->assertDatabaseMissing('adjustment_reasons', ['id' => 'takehome']);
    }

    public function test_only_an_administrator_can_change_the_reasons(): void
    {
        $this->actingAs(User::factory()->role('b-manager')->create());

        $this->postJson('/api/db/adjreasons', ['name' => 'Theft', 'dir' => 'out', 'at' => 1])->assertForbidden();
        $this->deleteJson('/api/db/adjreasons/waste')->assertForbidden();
        $this->assertDatabaseHas('adjustment_reasons', ['id' => 'waste']);
    }
}
