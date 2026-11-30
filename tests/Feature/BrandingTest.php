<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    /** A real 1×1 PNG, so the upload is recognised as a picture. */
    private function png(): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent('logo.png', $bytes);
    }

    public function test_the_standard_name_and_description_are_shown_until_changed(): void
    {
        $this->get('/login')->assertSee('<title>Sign in · Butchery log</title>', false)->assertSee('Receiving, slaughter, sales and payments');
        $this->getJson('/api/v1/brand')->assertOk()->assertJsonPath('name', 'Butchery log')->assertJsonPath('logo', null);
        $this->get('/brand/logo')->assertNotFound();
    }

    public function test_an_administrator_can_change_the_name_description_and_logo(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/api/branding', ['name' => 'Kajiado Meats', 'description' => 'Fresh goat and beef', 'logo' => $this->png()], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('name', 'Kajiado Meats')->assertJsonPath('hasLogo', true);

        $this->actingAs($admin)->get('/')->assertSee('<title>Kajiado Meats</title>', false)->assertSee('Fresh goat and beef')->assertSee('/brand/logo?v=', false);
        auth()->guard('web')->logout(); // the sign-in page is for people not signed in
        $this->get('/login')->assertSee('Kajiado Meats');
        $logo = $this->get('/brand/logo?v=1')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/brand/logo', ['If-None-Match' => $logo->headers->get('ETag')])->assertStatus(304);
        $this->getJson('/api/v1/brand')->assertJsonPath('name', 'Kajiado Meats')->assertJsonPath('description', 'Fresh goat and beef');
    }

    public function test_empty_values_go_back_to_the_standard_ones_and_the_logo_can_be_removed(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/api/branding', ['name' => 'Kajiado Meats', 'logo' => $this->png()], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($admin)->post('/api/branding', ['name' => '', 'description' => '', 'removeLogo' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('name', 'Butchery log')->assertJsonPath('hasLogo', false);
        $this->get('/brand/logo')->assertNotFound();
    }

    public function test_saving_without_a_new_logo_keeps_the_old_one(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/api/branding', ['logo' => $this->png()], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($admin)->post('/api/branding', ['name' => 'Kajiado Meats'], ['Accept' => 'application/json'])->assertJsonPath('hasLogo', true);
    }

    public function test_only_an_administrator_can_change_them(): void
    {
        $this->actingAs(User::factory()->role('b-manager')->create())
            ->post('/api/branding', ['name' => 'Mine'], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_the_logo_must_be_a_small_picture(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/api/branding', ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->actingAs($admin)->post('/api/branding', ['logo' => UploadedFile::fake()->image('big.png')->size(600)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');
    }

    public function test_the_standard_description_follows_the_language_but_a_custom_one_is_shown_as_typed(): void
    {
        $this->get('/login?lang=sw')->assertSee('Mapokezi, uchinjaji, mauzo na malipo');

        $this->actingAs(User::factory()->admin()->create())->post('/api/branding', ['description' => 'Nyama safi'], ['Accept' => 'application/json'])->assertOk();
        $this->getJson('/api/v1/brand', ['Accept-Language' => 'sw'])->assertJsonPath('description', 'Nyama safi');
    }
}
