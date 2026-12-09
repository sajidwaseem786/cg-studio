<?php

namespace Database\Seeders;

use App\Models\PrevizWorld;
use App\Models\Project;
use App\Models\ProjectStory;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Demo Story & Synopsis versions for the demo productions, plus a 3D World blocking set-up for the farm demo. */
class DemoStorySeeder extends Seeder
{
    private const STORIES = [
        'The Last Harbour' => ['A filmmaker returns to a harbour to uncover a family secret.', 'Maya arrives at dusk, carrying a letter that changes her understanding of home. Between the fish market and her grandfather’s boat she pieces together why her mother left, and decides whether to stay.', 'Belonging · memory · reconciliation', 'intimate', 'Drama', 'Bittersweet', 'Adults', 'Home is not a place but the people who wait for you.', "Arrival at dusk → the letter → the harbour master's silence → the boat → confrontation → the choice to stay", 'Keep Maya’s red coat and the letter in every scene. Single harbour location.'],
        'Northbound' => ['Two estranged brothers drive north to scatter their father’s ashes and find the road keeps choosing for them.', 'A breakdown, a blizzard and a hitch-hiker force Jonas and Elias to talk for the first time in ten years. By the time they reach the lake, the ashes are the easy part.', 'Brotherhood · forgiveness · the road', 'nostalgia', 'Drama', 'Warm and playful', 'Adults', 'You cannot outrun family; you can only drive with it.', 'Setup → departure → breakdown → blizzard night → the hitch-hiker → the lake → resolution', 'Same car and licence plate throughout; winter light.'],
        'Paper Lanterns' => ['On the night of the lantern festival, a shy girl must deliver her late grandmother’s lantern before the river carries the others away.', 'Mei races through crowded streets with a fragile paper lantern, helped by a street musician and a lost dog, and learns to let go of what she cannot keep.', 'Loss · hope', 'mystery', 'Fantasy', 'Hopeful', 'Family', 'Letting go is also a way of remembering.', 'Lantern found → festival begins → lantern torn → repair with help → the river → release', 'Night exteriors only; warm lantern light as the key light.'],
        'The Quiet Hour' => ['In a hospital at 3 a.m., a night nurse and a sleepless patient trade stories until morning.', 'Over one long night shift, Ana and Mr. Okafor discover they grew up on the same street. When the alarms come, the quiet hour is what both of them hold on to.', 'Connection · mortality · kindness', 'intimate', 'Drama', 'Calm', 'Adults', 'Small kindness is what we remember.', 'Night shift → the sleepless patient → the shared street → the alarm → dawn', 'Single ward location; no graphic medical detail.'],
        'Salt & Smoke' => ['A young cook has one service to win back her family’s smokehouse from the developer who bought it.', 'Lena cooks her grandfather’s last menu for the critic, the developer and the town, while the smokehouse fire she cannot control becomes the dish nobody expected.', 'Tradition · courage', 'nostalgia', 'Comedy', 'Warm and playful', 'General audience', 'Recipes are memories you can share.', 'The sale → the bet → prep → the fire → service → the verdict', 'Kitchen and dining room only.'],
        'Toffee' => ['A small pup with a big dream gets one chance to help drive the farm tractor before the rain comes.', 'Toffee wakes up determined to help Farmer Rosa bring in the hay. With Button the goat and the old red tractor, the morning becomes a race against the clouds — and Toffee learns that helping looks different for everyone.', 'Friendship · teamwork', 'nostalgia', 'Comedy', 'Warm and playful', 'Children (4–7)', 'Even the smallest helper can make a big difference.', 'Morning wish → the tractor → Button joins → the stuck wheel → teamwork → hay in before the rain', 'Family friendly; keep Toffee’s red collar and the red tractor in every shot.'],
    ];

    public function run(): void
    {
        $demo = User::where('email', 'demo@cgstudio.test')->first();
        if (! $demo) {
            return;
        }
        foreach ($demo->projects()->get() as $project) {
            $data = collect(self::STORIES)->first(fn ($s, $title) => str_starts_with($project->title, $title));
            if (! $data || $project->stories()->exists()) {
                continue;
            }
            [$logline, $synopsis, $themes, $direction, $genre, $tone, $audience, $message, $beats, $constraints] = $data;
            $approved = $project->stages()->where('stage', 'story')->value('status') === 'approved';
            ProjectStory::create([
                'project_id' => $project->id, 'version' => 1, 'status' => $approved ? 'approved' : 'draft',
                'logline' => $logline, 'synopsis' => $synopsis, 'themes' => $themes, 'direction' => $direction,
                'working_title' => preg_replace('/ \(Demo\)$/', '', $project->title), 'genre' => $genre, 'tone' => $tone, 'audience' => $audience,
                'theme_message' => $message, 'structure' => 'Three act', 'beats' => $beats, 'constraints' => $constraints,
                'approved_by' => $approved ? $demo->id : null, 'approved_at' => $approved ? now() : null,
            ]);
        }

        // Farm demo: a blocking set-up for the first shot (tractor + goat in the field).
        $farm = $demo->projects()->where('title', 'like', 'Toffee%')->first();
        $shot = $farm?->shots()->orderBy('position')->first();
        if ($shot && ! PrevizWorld::where('shot_id', $shot->id)->exists()) {
            PrevizWorld::create(['project_id' => $farm->id, 'shot_id' => $shot->id, 'block_rev' => 0, 'state' => [
                'world' => 'Forest', 'action' => 'Walk', 'move' => 'Tracking', 'duration' => (float) max(1, min(30, round($shot->duration_seconds) ?: 5)),
                'yaw' => 35, 'dist' => 10, 'height' => 1.2, 'fov' => 50, 'travel' => 6, 'keys' => [], 'target' => 'TOFFEE', 't' => 0,
                'elements' => [
                    ['id' => 'BL-1', 'type' => 'Vehicle', 'name' => 'Red tractor', 'x' => 3, 'z' => -2, 'endX' => 3, 'endZ' => 4, 'y' => 0, 'w' => 1.8, 'h' => 1.5, 'l' => 4, 'rotation' => 0, 'moving' => true, 'color' => '#b5483f'],
                    ['id' => 'BL-2', 'type' => 'Animal', 'name' => 'Button (goat)', 'x' => -2, 'z' => 1, 'endX' => -2, 'endZ' => 1, 'y' => 0, 'w' => .8, 'h' => 1, 'l' => 1.6, 'rotation' => 30, 'moving' => false, 'color' => '#d9d2c3'],
                    ['id' => 'BL-3', 'type' => 'Barrier', 'name' => 'Hay bales', 'x' => -4, 'z' => 5, 'endX' => -4, 'endZ' => 5, 'y' => 0, 'w' => 2, 'h' => 1, 'l' => .45, 'rotation' => 0, 'moving' => false, 'color' => '#c09c58'],
                ],
            ]]);
        }
    }
}
