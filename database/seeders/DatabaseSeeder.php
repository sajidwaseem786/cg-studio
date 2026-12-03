<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PresetSeeder::class);

        User::firstOrCreate(
            ['email' => 'demo@cgstudio.test'],
            ['name' => 'Demo User', 'password' => bcrypt('password')]
        );
    }
}
