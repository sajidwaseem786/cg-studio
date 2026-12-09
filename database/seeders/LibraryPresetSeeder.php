<?php

namespace Database\Seeders;

use App\Models\LibraryPreset;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Standard creative presets of the Preset Settings library (same categories, controls and
 * options as the Studio Master V1.23 prototype), plus a few demo custom presets.
 */
class LibraryPresetSeeder extends Seeder
{
    public function run(): void
    {
        // Insert the standard presets that are missing (safe to re-run after the data file grows).
        $have = LibraryPreset::whereNull('user_id')->get(['field', 'name'])->map(fn ($p) => $p->field.'#'.$p->name)->flip();
        $rows = json_decode(file_get_contents(database_path('data/preset-library.json')), true);
        $now = now();
        $missing = [];
        foreach ($rows as $i => $r) {
            if (! isset($have[$r['field'].'#'.$r['name']])) {
                $missing[] = [
                    'user_id' => null, 'category' => $r['category'], 'field' => $r['field'], 'field_label' => $r['field_label'],
                    'name' => $r['name'], 'value' => $r['value'], 'svg' => $r['svg'] ?? null, 'tags' => null,
                    'is_public' => false, 'position' => $i, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($missing, 200) as $chunk) {
            LibraryPreset::insert($chunk);
        }

        $demo = User::where('email', 'demo@cgstudio.test')->first();
        if (! $demo) {
            return;
        }
        $this->profile($demo);
        if (LibraryPreset::where('user_id', $demo->id)->where('field', '!=', 'camera|profile')->exists()) {
            return;
        }
        $custom = [
            ['camera', 'camera|movement', 'Camera movements', 'Tractor follow — low dolly', 'Low dolly tracking alongside the tractor at wheel height, steady pace, keep Toffee in the left third.', ['farm', 'tracking']],
            ['camera', 'camera|angle', 'Camera angle', 'Kid’s-eye view', 'Camera at a child’s eye height (about 1 m), slightly low angle looking up at the animals.', ['family', 'low']],
            ['visual', 'asset|image|light', 'Lighting', 'Warm barn morning', 'Soft golden morning light through barn doors, gentle haze, warm highlights, soft shadows.', ['farm', 'golden hour']],
            ['visual', 'asset|video|style', 'Visual style', 'Storybook 3D', 'Bright stylised 3D animation, rounded shapes, saturated but soft colours, family film look.', ['animation', 'kids']],
            ['character', 'asset|character|costume', 'Clothing, footwear, accessories and makeup', 'Farm overalls', 'Blue denim overalls, red checked shirt, yellow rubber boots, straw hat.', ['farm', 'wardrobe']],
            ['environment', 'asset|environment|weather', 'Weather', 'After the rain', 'Wet ground with puddles, clearing clouds, sparkling droplets on grass.', ['rain', 'fresh']],
            ['action', 'asset|performance|action', 'Action', 'Happy hop', 'Small excited hop on the spot, tail wagging, then looks to camera.', ['animal', 'joy']],
            ['voice', 'asset|voice|delivery', 'Delivery', 'Bedtime narrator', 'Calm, warm narration, slow pace with soft smiles in the voice, gentle pauses.', ['narration', 'calm']],
            ['audio', 'asset|sound|genre', 'Genre / style', 'Country picnic', 'Light acoustic guitar and banjo, playful whistling melody, 100 BPM.', ['music', 'farm']],
            ['continuity', 'asset|video|continuity', 'Continuity / subject identity notes', 'Keep Toffee’s collar', 'Toffee always wears the red collar with the bell; same fur colour in every shot.', ['identity']],
            ['story', 'asset|voice|tone', 'Tone', 'Gentle humour', 'Light-hearted, kind humour suitable for young children; no sarcasm.', ['family']],
        ];
        foreach ($custom as $i => [$cat, $field, $label, $name, $value, $tags]) {
            LibraryPreset::create([
                'user_id' => $demo->id, 'category' => $cat, 'field' => $field, 'field_label' => $label,
                'name' => $name, 'value' => $value, 'tags' => $tags, 'is_public' => $i < 2, 'position' => $i,
            ]);
        }
    }

    /** A saved Director Vision profile taken from the farm demo's first shot. */
    private function profile(User $demo): void
    {
        $shot = \App\Models\Shot::whereHas('project', fn ($q) => $q->where('user_id', $demo->id)->where('title', 'like', 'Toffee%'))->orderBy('position')->first();
        if (! $shot || LibraryPreset::where('user_id', $demo->id)->where('field', 'camera|profile')->exists()) {
            return;
        }
        LibraryPreset::create([
            'user_id' => $demo->id, 'category' => 'camera', 'field' => 'camera|profile', 'field_label' => 'Director Vision profile',
            'name' => 'Tractor day — wide tracking', 'value' => \App\Support\CameraPresetMap::describe($shot),
            'meta' => ['framing' => $shot->framing, 'angle' => $shot->angle, 'movement' => $shot->movement, 'lens_mm' => $shot->lens_mm,
                'lighting' => $shot->lighting, 'exposure' => $shot->exposure, 'from_shot' => $shot->code()],
            'is_public' => false, 'position' => 0,
        ]);
    }
}
