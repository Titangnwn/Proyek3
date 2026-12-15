<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_access_admin_endpoints(): void
    {
        $user = User::query()->create([
            'name' => 'Regular User',
            'email' => 'regular@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        $this->actingAs($user)
            ->getJson('/api/admin/dashboard')
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson('/api/admin/users')
            ->assertForbidden();
    }

    public function test_admin_can_moderate_reports_and_manage_user_roles_with_last_admin_guard(): void
    {
        Storage::fake('public');

        $admin = User::query()->create([
            'name' => 'Admin Utama',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);

        $user = User::query()->create([
            'name' => 'Warga',
            'email' => 'warga@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        $report = Report::query()->create([
            'user_id' => $user->id,
            'category' => 'Pohon Tumbang',
            'title' => 'Pohon Tumbang Dipatiukur',
            'description' => 'Menghalangi satu jalur.',
            'address' => 'Jl. Dipatiukur',
            'area' => 'Bandung Utara',
            'latitude' => -6.893,
            'longitude' => 107.618,
            'status' => 'PENDING',
        ]);

        $photoPath = UploadedFile::fake()->image('pohon.jpg')->store('reports', 'public');
        $report->images()->create([
            'image_path' => $photoPath,
            'original_name' => 'pohon.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
        ]);

        // ACC
        $this->actingAs($admin)
            ->patchJson("/api/admin/reports/{$report->id}/status", ['status' => 'CONFIRMED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'CONFIRMED');
        $this->assertNotNull($report->fresh()->approved_at);

        // Resolve
        $this->actingAs($admin)
            ->patchJson("/api/admin/reports/{$report->id}/status", ['status' => 'RESOLVED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'RESOLVED');
        $this->assertNotNull($report->fresh()->resolved_at);

        // Last admin guard prevents demoting sole admin
        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$admin->id}/role", ['role' => 'user'])
            ->assertUnprocessable();

        // Promote regular user to admin
        $this->actingAs($admin)
            ->patchJson("/api/admin/users/{$user->id}/role", ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'admin');

        // Delete report also deletes stored image
        $this->actingAs($admin)
            ->deleteJson("/api/admin/reports/{$report->id}")
            ->assertOk();

        $this->assertDatabaseCount('reports', 0);
        Storage::disk('public')->assertMissing($photoPath);
    }
}
