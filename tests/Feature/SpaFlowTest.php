<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SpaFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_end_to_end_user_and_admin_workflow(): void
    {
        Storage::fake('public');

        $user = User::query()->create([
            'name' => 'Warga Uji',
            'email' => 'wargauji@example.com',
            'password' => Hash::make('user1234'),
            'role' => 'user',
        ]);

        $admin = User::query()->create([
            'name' => 'Admin Uji',
            'email' => 'adminuji@example.com',
            'password' => Hash::make('admin1234'),
            'role' => 'admin',
        ]);

        // 1. CSRF cookie endpoint works
        $this->withHeaders(['Referer' => 'http://127.0.0.1:8000'])
            ->get('/sanctum/csrf-cookie')
            ->assertNoContent();

        // 2. User submits report
        $createRes = $this->actingAs($user)
            ->post('/api/reports', [
                'category' => 'Banjir',
                'title' => 'Genangan Buahbatu',
                'description' => 'Air menggenangi simpang Buahbatu.',
                'address' => 'Jl. Buahbatu, Bandung',
                'area' => 'Bandung Selatan',
                'latitude' => -6.9451,
                'longitude' => 107.6242,
                'photo' => UploadedFile::fake()->image('buahbatu.png', 600, 400),
            ], ['Accept' => 'application/json']);

        $createRes->assertCreated();
        $reportId = $createRes->json('data.id');

        // 3. Pending report is NOT on public map yet
        $this->getJson('/api/reports/map')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // 4. User sees report in own history
        $this->actingAs($user)
            ->getJson('/api/my-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'PENDING');

        // 5. Admin approves report -> appears on public map
        $this->actingAs($admin)
            ->patchJson("/api/admin/reports/{$reportId}/status", ['status' => 'CONFIRMED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'CONFIRMED');

        $this->getJson('/api/reports/map')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reportId);

        // 6. User comments with photo
        $commentRes = $this->actingAs($user)
            ->post("/api/reports/{$reportId}/comments", [
                'comment' => 'Sudah mulai surut.',
                'photo' => UploadedFile::fake()->image('surut.webp', 400, 300),
            ], ['Accept' => 'application/json']);

        $commentRes->assertCreated();
        $commentId = $commentRes->json('data.id');

        // 7. Owner can delete own comment
        $this->actingAs($user)
            ->deleteJson("/api/comments/{$commentId}")
            ->assertOk();

        // 8. Admin resolves report -> removed from public map, preserved in user history
        $this->actingAs($admin)
            ->patchJson("/api/admin/reports/{$reportId}/status", ['status' => 'RESOLVED'])
            ->assertOk()
            ->assertJsonPath('data.status', 'RESOLVED');

        $this->getJson('/api/reports/map')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($user)
            ->getJson('/api/my-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'RESOLVED');
    }
}
