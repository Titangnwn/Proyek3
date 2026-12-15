<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CommentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_comment_with_photo_and_max_500_chars_is_enforced(): void
    {
        Storage::fake('public');

        $user = User::query()->create([
            'name' => 'Warga Bandung',
            'email' => 'warga@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        $report = Report::query()->create([
            'user_id' => $user->id,
            'category' => 'Banjir',
            'title' => 'Banjir Dayeuhkolot',
            'description' => 'Genangan air di jalan utama.',
            'address' => 'Dayeuhkolot',
            'area' => 'Bandung Selatan',
            'latitude' => -6.985,
            'longitude' => 107.626,
            'status' => 'CONFIRMED',
            'approved_at' => now()->subHour(),
            'last_activity_at' => now()->subHour(),
        ]);

        // Over 500 characters rejected
        $this->actingAs($user)
            ->postJson("/api/reports/{$report->id}/comments", [
                'comment' => str_repeat('a', 501),
            ])
            ->assertUnprocessable();

        // Valid comment with photo accepted
        $response = $this->actingAs($user)
            ->post("/api/reports/{$report->id}/comments", [
                'comment' => 'Kondisi air mulai surut perlahan.',
                'photo' => UploadedFile::fake()->image('update.jpg', 640, 480),
            ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.comment', 'Kondisi air mulai surut perlahan.');

        $comment = Comment::query()->firstOrFail();
        $this->assertCount(1, $comment->images);
        Storage::disk('public')->assertExists($comment->images->first()->image_path);
    }

    public function test_user_cannot_delete_other_users_comment_but_admin_can(): void
    {
        Storage::fake('public');

        $owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);
        $other = User::query()->create([
            'name' => 'Other',
            'email' => 'other@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);

        $report = Report::query()->create([
            'user_id' => $owner->id,
            'category' => 'Kemacetan',
            'title' => 'Macet Pasteur',
            'description' => 'Antrean panjang.',
            'address' => 'Jl. Pasteur',
            'area' => 'Bandung Barat',
            'latitude' => -6.8898,
            'longitude' => 107.5787,
            'status' => 'CONFIRMED',
            'approved_at' => now(),
            'last_activity_at' => now(),
        ]);

        $comment = $report->comments()->create([
            'user_id' => $owner->id,
            'comment' => 'Update situasi terkini.',
        ]);

        $this->actingAs($other)
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertForbidden();

        $this->actingAs($admin)
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertOk();

        $this->assertDatabaseCount('comments', 0);
    }
}
