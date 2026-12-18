<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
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

        // Module 1 review data (skips itself if already present).
        $this->call(DemoProductionSeeder::class);
        $this->call(DemoCharactersSeeder::class);
        $this->call(DemoStoryboardSeeder::class);
        $this->call(DemoShotsSeeder::class);
        $this->call(DemoGenerationSeeder::class);
        $this->call(DemoSaltSmokeSeeder::class);
        $this->call(DemoFarmAdventureSeeder::class); // 2-minute demo through all modules (incl. post-production)
        $this->call(LibraryPresetSeeder::class); // Preset Settings creative library + demo custom presets
        $this->call(VisualCatalogueSeeder::class); // V1.37 central visual catalogue (Mini Wiki, preset visuals)
        $this->call(DemoStorySeeder::class);
        $this->call(DemoRunwareSeeder::class); // V1.41 Runware sample routes and jobs (unverified, no provider call) // Story & Synopsis versions + 3D World blocking for the farm demo
    }
}
