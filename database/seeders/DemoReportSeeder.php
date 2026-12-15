<?php

namespace Database\Seeders;

use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoReportSeeder extends Seeder
{
    /**
     * Seed demonstration reports clearly flagged with is_demo = true.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $demoUser = User::query()->where('email', 'user@gmail.com')->first();
        $demoAdmin = User::query()->where('email', 'admin@gmail.com')->first();

        if (! $demoUser || ! $demoAdmin) {
            return;
        }

        $now = now();

        $demoReports = [
            [
                'user_id' => $demoUser->id,
                'category' => 'Banjir',
                'title' => '[DEMO] Banjir di Jalan Soekarno Hatta',
                'description' => 'Data demonstrasi: Genangan air menghambat kendaraan yang melintas dekat area perkantoran.',
                'address' => 'Jl. Soekarno Hatta, Bandung',
                'area' => 'Bandung Timur',
                'latitude' => -6.9319000,
                'longitude' => 107.6385000,
                'status' => 'CONFIRMED',
                'is_demo' => true,
                'approved_at' => $now->copy()->subHours(2),
                'resolved_at' => null,
                'last_activity_at' => $now->copy()->subHours(2),
                'created_at' => $now->copy()->subHours(3),
            ],
            [
                'user_id' => $demoUser->id,
                'category' => 'Kebakaran',
                'title' => '[DEMO] Kebakaran di area pasar Antapani',
                'description' => 'Data demonstrasi: Terdapat kebakaran kecil di kios pasar yang mulai mengepul.',
                'address' => 'Pasar Antapani, Bandung',
                'area' => 'Bandung Timur',
                'latitude' => -6.9207000,
                'longitude' => 107.6947000,
                'status' => 'PENDING',
                'is_demo' => true,
                'approved_at' => null,
                'resolved_at' => null,
                'last_activity_at' => null,
                'created_at' => $now->copy()->subHours(1),
            ],
            [
                'user_id' => $demoUser->id,
                'category' => 'Pohon Tumbang',
                'title' => '[DEMO] Pohon tumbang di Dago',
                'description' => 'Data demonstrasi: Pohon tumbang menutup sebagian jalan dan mengganggu lalu lintas.',
                'address' => 'Jl. Dago, Bandung',
                'area' => 'Bandung Utara',
                'latitude' => -6.8617000,
                'longitude' => 107.6081000,
                'status' => 'RESOLVED',
                'is_demo' => true,
                'approved_at' => $now->copy()->subHours(18),
                'resolved_at' => $now->copy()->subHours(12),
                'last_activity_at' => $now->copy()->subHours(12),
                'created_at' => $now->copy()->subHours(20),
            ],
            [
                'user_id' => $demoUser->id,
                'category' => 'Kemacetan',
                'title' => '[DEMO] Kemacetan di Jalan Pasteur',
                'description' => 'Data demonstrasi: Kepadatan lalu lintas meningkat karena arus kendaraan dari arah barat.',
                'address' => 'Jl. Pasteur, Bandung',
                'area' => 'Bandung Barat',
                'latitude' => -6.8898000,
                'longitude' => 107.5787000,
                'status' => 'CONFIRMED',
                'is_demo' => true,
                'approved_at' => $now->copy()->subHours(4),
                'resolved_at' => null,
                'last_activity_at' => $now->copy()->subHours(4),
                'created_at' => $now->copy()->subHours(5),
            ],
            [
                'user_id' => $demoAdmin->id,
                'category' => 'Tanah Longsor',
                'title' => '[DEMO] Tanah longsor di kawasan Cibiru',
                'description' => 'Data demonstrasi: Tanah bergerak di tepi jalan dan menutup akses kendaraan ringan.',
                'address' => 'Cibiru, Bandung',
                'area' => 'Bandung Timur',
                'latitude' => -6.9151000,
                'longitude' => 107.7035000,
                'status' => 'CONFIRMED',
                'is_demo' => true,
                'approved_at' => $now->copy()->subHours(6),
                'resolved_at' => null,
                'last_activity_at' => $now->copy()->subHours(6),
                'created_at' => $now->copy()->subHours(7),
            ],
        ];

        foreach ($demoReports as $reportData) {
            Report::query()->firstOrCreate(
                [
                    'title' => $reportData['title'],
                    'is_demo' => true,
                ],
                $reportData
            );
        }
    }
}
