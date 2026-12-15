<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_role_is_always_user(): void
    {
        $response = $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->postJson('/api/auth/register', [
                'name' => 'Budi Santoso',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
                'role' => 'admin',
            ]);

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'data' => [
                    'user' => [
                        'name' => 'Budi Santoso',
                        'email' => 'budi@example.com',
                        'role' => 'user',
                    ],
                ],
            ]);

        $user = User::query()->where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame('user', $user->role);
        $this->assertNotSame('rahasia123', $user->password);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        $this->assertArrayNotHasKey('password', $response->json('data.user'));
    }

    public function test_duplicate_email_registration_is_rejected(): void
    {
        User::query()->create([
            'name' => 'Existing User',
            'email' => 'dup@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Another User',
            'email' => 'dup@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_login_logout_profile_and_password_update(): void
    {
        $user = User::query()->create([
            'name' => 'Siti Aminah',
            'email' => 'siti@example.com',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);

        // Wrong password rejected
        $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->postJson('/api/auth/login', [
                'email' => 'siti@example.com',
                'password' => 'wrongpass',
            ])
            ->assertUnauthorized();

        // Valid login succeeds
        $login = $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->postJson('/api/auth/login', [
                'email' => 'siti@example.com',
                'password' => 'password123',
            ]);

        $login->assertOk()
            ->assertJsonPath('data.user.email', 'siti@example.com');

        // Authenticated /me
        $this->actingAs($user)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Siti Aminah');

        // Profile update
        $this->actingAs($user)
            ->putJson('/api/auth/profile', [
                'name' => 'Siti Aminah Updated',
                'phone' => '081299998888',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Siti Aminah Updated');

        // Password update
        $this->actingAs($user)
            ->putJson('/api/auth/password', [
                'current_password' => 'password123',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));

        // Logout
        $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->actingAs($user)
            ->postJson('/api/auth/logout')
            ->assertOk();
    }
}
