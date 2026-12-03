<?php

namespace Database\Seeders;

use App\Models\Preset;
use Illuminate\Database\Seeder;

class PresetSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            'genre' => ['Drama', 'Comedy', 'Thriller', 'Horror', 'Sci-Fi', 'Action', 'Romance', 'Documentary'],
            'target_audience' => ['General audience', 'Children', 'Teens', 'Young adults', 'Adults', 'Family'],
            'project_brief' => ['Narrative short', 'Brand story', 'Social-first video', 'Festival piece', 'Music-driven piece'],
            'visual_approach' => ['Cinematic realism', 'Stylized illustration', 'Film noir', 'Handheld documentary', 'Animated'],
        ];

        foreach ($data as $category => $names) {
            foreach ($names as $name) {
                Preset::firstOrCreate(['user_id' => null, 'category' => $category, 'name' => $name]);
            }
        }
    }
}