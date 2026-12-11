<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_is_the_default(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel'])
            ->assertJsonPath('message', 'The email or password is not correct.');
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertJsonPath('user.locale', 'en');
    }

    public function test_choosing_swahili_is_saved_and_server_messages_follow_it(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/me/locale', ['locale' => 'sw'])->assertOk();

        $this->assertSame('sw', $user->fresh()->locale);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('locale', 'sw');
        $this->postJson('/api/v1/payments', ['customer' => 'missing', 'amount' => 10, 'method' => 'Cash'])
            ->assertNotFound()->assertJsonPath('message', 'Mteja huyo hayupo tena.');
    }

    public function test_messages_with_values_are_translated(): void
    {
        $store = app(DocumentStore::class);
        $room = $store->add('coldrooms', ['name' => 'Room A', 'obH' => 2, 'at' => 1]);
        $rep = $store->add('reps', ['name' => 'Rep One', 'cr' => $room, 'at' => 1]);
        $store->set('settings', 'walkin', ['pl' => $store->add('pricelists', ['name' => 'W', 'prices' => ['goat' => ['Head' => 300]], 'at' => 1])]);
        // An administrator, who may sell with every price list.
        Sanctum::actingAs(User::factory()->admin()->create(['locale' => 'sw']));

        $this->postJson('/api/v1/sales', ['rep' => $rep, 'animal' => 'goat', 'item' => 'Head', 'qty' => 5])
            ->assertUnprocessable()->assertJsonPath('message', 'Akiba haitoshi. Imebaki 2 pcs tu ya kichwa (mbuzi) katika Room A.');
    }

    public function test_validation_messages_follow_the_language(): void
    {
        Sanctum::actingAs(User::factory()->create(['locale' => 'sw']));

        $this->postJson('/api/v1/payments', [])
            ->assertUnprocessable()->assertJsonPath('errors.customer.0', 'Sehemu ya mteja inahitajika.');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/me/locale', ['locale' => 'xx'])->assertUnprocessable();
    }

    public function test_the_app_can_ask_for_swahili_before_sign_in(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel'], ['Accept-Language' => 'sw'])
            ->assertJsonPath('message', 'Barua pepe au nenosiri si sahihi.');
    }

    public function test_the_sign_in_page_can_switch_language(): void
    {
        $this->get('/login')->assertSee('Keep me signed in on this device')->assertSee('Kiswahili');
        $this->get('/login?lang=sw')->assertSee('Nibakize nimeingia kwenye kifaa hiki');
        $this->get('/login')->assertSee('Nibakize nimeingia kwenye kifaa hiki');
    }

    public function test_the_web_page_carries_the_translations_for_the_persons_language(): void
    {
        $this->actingAs(User::factory()->create(['locale' => 'sw']))->get('/')
            ->assertOk()->assertSee('lang="sw"', false)->assertSee('Umeingia kama')->assertSee('Pokea wanyama');
        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()->assertSee('lang="en"', false)->assertDontSee('Pokea wanyama');
    }
}
