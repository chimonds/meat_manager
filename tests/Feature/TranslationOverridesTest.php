<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TranslationOverridesTest extends TestCase
{
    use RefreshDatabase;

    private const MISSING = 'That customer no longer exists.';

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_the_page_lists_every_text_with_its_translation(): void
    {
        $rows = collect($this->actingAs($this->admin())->getJson('/api/translations/sw')->assertOk()->json())->keyBy('key');

        $this->assertSame('Mteja huyo hayupo tena.', $rows[self::MISSING]['original']);
        $this->assertNull($rows[self::MISSING]['value']);
        $this->assertGreaterThan(500, $rows->count());
    }

    public function test_a_changed_swahili_translation_is_used_by_the_server_and_the_web_page(): void
    {
        $this->actingAs($this->admin())->putJson('/api/translations/sw', ['key' => self::MISSING, 'value' => 'Mteja huyu hayupo.'])->assertOk();

        Sanctum::actingAs(User::factory()->create(['locale' => 'sw']));
        $this->postJson('/api/v1/payments', ['customer' => 'gone', 'amount' => 5, 'method' => 'Cash'])->assertJsonPath('message', 'Mteja huyu hayupo.');
        $this->actingAs(User::factory()->create(['locale' => 'sw']))->get('/')->assertSee('Mteja huyu hayupo.');
    }

    public function test_english_text_can_be_reworded_too(): void
    {
        $this->actingAs($this->admin())->putJson('/api/translations/en', ['key' => self::MISSING, 'value' => 'We cannot find that customer.'])->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/payments', ['customer' => 'gone', 'amount' => 5, 'method' => 'Cash'])->assertJsonPath('message', 'We cannot find that customer.');
    }

    public function test_a_translation_must_keep_the_placeholders(): void
    {
        $key = 'Delivery date: :date';

        $this->actingAs($this->admin())->putJson('/api/translations/sw', ['key' => $key, 'value' => 'Tarehe ya shehena'])
            ->assertUnprocessable()->assertJsonPath('message', 'The translation must keep these placeholders exactly as they are: :date');
        $this->actingAs($this->admin())->putJson('/api/translations/sw', ['key' => $key, 'value' => 'Shehena ya tarehe :date'])->assertOk();
    }

    public function test_only_texts_the_app_uses_can_be_changed(): void
    {
        $this->actingAs($this->admin())->putJson('/api/translations/sw', ['key' => 'Not a real text', 'value' => 'x'])->assertUnprocessable();
        $this->actingAs($this->admin())->putJson('/api/translations/xx', ['key' => self::MISSING, 'value' => 'x'])->assertNotFound();
    }

    public function test_reset_goes_back_to_the_original(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/api/translations/sw', ['key' => self::MISSING, 'value' => 'Mteja huyu hayupo.'])->assertOk();

        $this->actingAs($admin)->postJson('/api/translations/sw/reset', ['key' => self::MISSING])->assertOk();

        $this->getJson('/api/v1/translations/sw')->assertExactJson(['locale' => 'sw', 'overrides' => []]);
        Sanctum::actingAs(User::factory()->create(['locale' => 'sw']));
        $this->postJson('/api/v1/payments', ['customer' => 'gone', 'amount' => 5, 'method' => 'Cash'])->assertJsonPath('message', 'Mteja huyo hayupo tena.');
    }

    public function test_the_app_gets_the_changes_without_signing_in(): void
    {
        $this->actingAs($this->admin())->putJson('/api/translations/sw', ['key' => 'Sign in', 'value' => 'Karibu ndani'])->assertOk();
        auth()->guard('web')->logout();

        $this->getJson('/api/v1/translations/sw')->assertOk()->assertJsonPath('overrides.Sign in', 'Karibu ndani');
    }

    public function test_only_an_administrator_can_see_or_change_translations(): void
    {
        $manager = User::factory()->role('b-manager')->create();

        $this->actingAs($manager)->getJson('/api/translations/sw')->assertForbidden();
        $this->actingAs($manager)->putJson('/api/translations/sw', ['key' => self::MISSING, 'value' => 'x'])->assertForbidden();
    }
}
