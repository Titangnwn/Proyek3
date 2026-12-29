<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthApiTest extends TestCase
{
    use RefreshDatabase;

    private function sampleGoogleTokenPayload(array $overrides = []): array
    {
        return array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-google-client-id.apps.googleusercontent.com',
            'sub' => '109876543210987654321',
            'email' => 'warga.asli@gmail.com',
            'email_verified' => 'true',
            'name' => 'Warga Asli Bandung',
            'picture' => 'https://lh3.googleusercontent.com/a/example-avatar',
            'exp' => (string) (time() + 3600),
        ], $overrides);
    }

    public function test_google_config_endpoint_reflects_env_configuration(): void
    {
        config(['services.google.client_id' => '']);

        $this->getJson('/api/auth/google/config')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'enabled' => false,
                    'client_id' => null,
                ],
            ]);

        config(['services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com']);

        $this->getJson('/api/auth/google/config')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'enabled' => true,
                    'client_id' => 'test-google-client-id.apps.googleusercontent.com',
                ],
            ]);
    }

    public function test_user_can_login_and_auto_register_with_verified_google_account(): void
    {
        config(['services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com']);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::response($this->sampleGoogleTokenPayload(), 200),
        ]);

        $response = $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->postJson('/api/auth/google', [
                'credential' => str_repeat('a', 40),
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.email', 'warga.asli@gmail.com')
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonPath('data.user.auth_provider', 'google')
            ->assertJsonPath('data.user.is_google_verified', true)
            ->assertJsonPath('data.user.has_password', false);

        $user = User::query()->where('email', 'warga.asli@gmail.com')->firstOrFail();
        $this->assertSame('109876543210987654321', $user->google_id);
        $this->assertTrue($user->is_google_verified);
        $this->assertNull($user->password);
        $this->assertAuthenticatedAs($user, 'web');

        // Google-only user can set an initial local password without current_password
        $this->actingAs($user)
            ->putJson('/api/auth/password', [
                'password' => 'lokal1234',
                'password_confirmation' => 'lokal1234',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('lokal1234', $user->fresh()->password));
    }

    public function test_existing_local_user_is_linked_and_verified_when_logging_in_with_google(): void
    {
        config(['services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com']);

        $existing = User::query()->create([
            'name' => 'Warga Lokal',
            'email' => 'warga.asli@gmail.com',
            'auth_provider' => 'local',
            'is_google_verified' => false,
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::response($this->sampleGoogleTokenPayload(), 200),
        ]);

        $response = $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->postJson('/api/auth/google', [
                'credential' => str_repeat('b', 40),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $existing->id)
            ->assertJsonPath('data.user.is_google_verified', true)
            ->assertJsonPath('data.user.has_password', true);

        $this->assertTrue($existing->fresh()->is_google_verified);
        $this->assertSame('109876543210987654321', $existing->fresh()->google_id);
    }

    public function test_google_login_rejects_mismatched_audience_or_unverified_email(): void
    {
        config(['services.google.client_id' => 'test-google-client-id.apps.googleusercontent.com']);

        Http::fake([
            'oauth2.googleapis.com/tokeninfo*' => Http::sequence()
                ->push($this->sampleGoogleTokenPayload(['aud' => 'other-app.apps.googleusercontent.com']), 200)
                ->push($this->sampleGoogleTokenPayload(['email_verified' => 'false']), 200),
        ]);

        $this->postJson('/api/auth/google', [
            'credential' => str_repeat('c', 40),
        ])->assertUnauthorized();

        $this->postJson('/api/auth/google', [
            'credential' => str_repeat('d', 40),
        ])->assertForbidden();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_login_returns_503_when_client_id_is_not_configured(): void
    {
        config(['services.google.client_id' => '']);

        $this->postJson('/api/auth/google', [
            'credential' => str_repeat('e', 40),
        ])->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
