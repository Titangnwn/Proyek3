<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database for development/demonstration.
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            DemoReportSeeder::class,
        ]);
    }
}
