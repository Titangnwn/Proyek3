<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email = 'reporter@example.com', string $role = 'user'): User
    {
        return User::query()->create([
            'name' => 'Reporter Test',
            'email' => $email,
            'password' => Hash::make('secret123'),
            'role' => $role,
        ]);
    }

    public function test_authenticated_user_can_create_report_with_photo_and_initial_status_is_pending(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();

        $response = $this->actingAs($user)
            ->post('/api/reports', [
                'category' => 'Banjir',
                'title' => 'Banjir di Gedebage',
                'description' => 'Air setinggi 40 cm menggenangi jalan utama.',
                'address' => 'Jl. Gedebage Selatan, Bandung',
                'area' => 'Bandung Timur',
                'latitude' => -6.9481,
                'longitude' => 107.6942,
                'status' => 'CONFIRMED', // should be ignored
                'photo' => UploadedFile::fake()->image('banjir.jpg', 800, 600),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.user_id', $user->id);

        $report = Report::query()->firstOrFail();
        $this->assertSame('PENDING', $report->status);
        $this->assertCount(1, $report->images);
        Storage::disk('public')->assertExists($report->images->first()->image_path);
    }

    public function test_invalid_file_upload_is_rejected(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();

        $response = $this->actingAs($user)
            ->post('/api/reports', [
                'category' => 'Banjir',
                'title' => 'Banjir di Cikutra',
                'description' => 'Keterangan cukup panjang untuk validasi.',
                'address' => 'Jl. Cikutra, Bandung',
                'area' => 'Bandung Timur',
                'latitude' => -6.8981,
                'longitude' => 107.6382,
                'photo' => UploadedFile::fake()->create('exploit.php', 10, 'application/x-php'),
            ], ['Accept' => 'application/json']);

        $response->assertUnprocessable();
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_map_endpoint_returns_only_confirmed_reports_within_24_hours(): void
    {
        $user = $this->makeUser();

        $activeConfirmed = Report::query()->create([
            'user_id' => $user->id,
            'category' => 'Banjir',
            'title' => 'Laporan Aktif',
            'description' => 'Masih dalam 24 jam.',
            'address' => 'Jl. Asia Afrika',
            'area' => 'Bandung Timur',
            'latitude' => -6.9211,
            'longitude' => 107.6095,
            'status' => 'CONFIRMED',
            'approved_at' => now()->subHours(2),
            'last_activity_at' => now()->subHours(2),
        ]);

        // Expired confirmed report (> 24h)
        Report::query()->create([
            'user_id' => $user->id,
            'category' => 'Kebakaran',
            'title' => 'Laporan Expired',
            'description' => 'Sudah lewat 24 jam.',
            'address' => 'Jl. Braga',
            'area' => 'Bandung Barat',
            'latitude' => -6.9178,
            'longitude' => 107.6091,
            'status' => 'CONFIRMED',
            'approved_at' => now()->subHours(30),
            'last_activity_at' => now()->subHours(25),
        ]);

        // Pending and Rejected should not appear on public map
        Report::query()->create([
            'user_id' => $user->id,
            'category' => 'Kemacetan',
            'title' => 'Laporan Pending',
            'description' => 'Belum dikonfirmasi.',
            'address' => 'Jl. Pasteur',
            'area' => 'Bandung Barat',
            'latitude' => -6.8898,
            'longitude' => 107.5787,
            'status' => 'PENDING',
        ]);

        $response = $this->getJson('/api/reports/map');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeConfirmed->id);
    }

    public function test_my_reports_only_returns_authenticated_users_reports(): void
    {
        $userA = $this->makeUser('a@example.com');
        $userB = $this->makeUser('b@example.com');

        $reportA = Report::query()->create([
            'user_id' => $userA->id,
            'category' => 'Banjir',
            'title' => 'Milik A',
            'description' => 'Laporan milik A.',
            'address' => 'Jl. A',
            'area' => 'Bandung Timur',
            'latitude' => -6.92,
            'longitude' => 107.62,
            'status' => 'PENDING',
        ]);

        $reportB = Report::query()->create([
            'user_id' => $userB->id,
            'category' => 'Kebakaran',
            'title' => 'Milik B',
            'description' => 'Laporan milik B.',
            'address' => 'Jl. B',
            'area' => 'Bandung Utara',
            'latitude' => -6.88,
            'longitude' => 107.61,
            'status' => 'PENDING',
        ]);

        $this->actingAs($userA)
            ->getJson('/api/my-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reportA->id);

        $this->actingAs($userA)
            ->getJson("/api/my-reports/{$reportB->id}")
            ->assertForbidden();
    }
}
