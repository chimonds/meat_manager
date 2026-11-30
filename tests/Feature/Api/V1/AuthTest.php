<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_that_works_for_later_requests(): void
    {
        $user = User::factory()->role('b-viewer')->create();

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 8']);

        $response->assertOk()
            ->assertJsonPath('user.id', (string) $user->id)
            ->assertJsonPath('user.perms.sales', 'view')
            ->assertJsonPath('user.manage', false);
        $this->withToken($response->json('token'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('email', $user->email);
    }

    public function test_login_with_a_wrong_password_is_refused(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel'])
            ->assertUnauthorized()->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_login_is_refused_for_a_switched_off_account(): void
    {
        $user = User::factory()->inactive()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertForbidden()->assertJsonPath('code', 'account_disabled');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel']);
        }

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel'])
            ->assertTooManyRequests();
    }

    public function test_requests_without_a_token_are_refused(): void
    {
        $this->getJson('/api/v1/lookups')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Pixel')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_token_stops_working_when_the_account_is_switched_off(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Pixel')->plainTextToken;
        $user->forceFill(['active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_switching_an_account_off_revokes_its_tokens(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $user->createToken('Pixel');

        $this->actingAs($admin)->postJson("/api/users/{$user->id}/active", ['active' => false])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_the_web_page_api_still_uses_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/db/suppliers', ['name' => 'Kajiado Farm', 'at' => 1])->assertCreated();
        $this->assertDatabaseHas('suppliers', ['name' => 'Kajiado Farm']);
    }
}
