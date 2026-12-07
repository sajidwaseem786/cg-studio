<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Preset;
use App\Models\ScreenplayAnalysis;
use App\Models\UpscaleJob;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Characters\CharacterService;
use App\Services\Generation\GenerationService;
use App\Services\Post\ResolveExporter;
use App\Services\Post\ReviewService;
use App\Services\Post\Timeline;
use App\Services\Post\TitleService;
use App\Services\Post\UpscaleService;
use App\Services\Screenplay\AnalysisApprovalService;
use App\Services\Screenplay\ScreenplayAnalysisService;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use App\Services\Storyboards\StoryboardService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

/**
 * "Toffee's Big Tractor Day (Demo)" — an ORIGINAL 2-minute kids' farm adventure (16:9, 24 fps), carried
 * through every module: project & folders → screenplay + approved breakdown → characters (portraits, looks,
 * narrator voice) → 3 storyboard sequences (21 panels) → 21 shots with frames, camera, lighting and a bridge
 * shot → takes and narration tracks → review decisions and notes, upscaling jobs, title animation, and a
 * DaVinci Resolve package.
 *
 * Everything is free: clips are cartoon placeholder renders (database/seeders/demo/farm, made in a browser
 * canvas), narration is Windows text-to-speech, and the upscaling jobs are SIMULATED (marked "demo"; the
 * 1080p "masters" are higher-resolution renders, nothing was sent to fal.ai). Pressing Resume on the
 * failed demo job, or Generate anywhere, does call fal.ai for real.
 *
 * php artisan db:seed --class=DemoFarmAdventureSeeder
 */
class DemoFarmAdventureSeeder extends Seeder
{
    public const TITLE = "Toffee's Big Tractor Day (Demo)";

    public const SCRIPT = <<<'FOUNTAIN'
Title: Toffee's Big Tractor Day
Credit: Demo short (16:9, about 2 minutes)

EXT. SUNNY HILL FARM - MORNING

Sunrise over the sunflowers. A little red tractor putters down the dirt track. TOFFEE (a golden puppy in a straw hat) steers. BUTTON (a small white goat kid) rides in the trailer.

NARRATOR (V.O.)
On Sunny Hill Farm, every morning starts with a ride.

Button sniffs a sunflower and sneezes. The tractor stops beside the big haystack.

EXT. HAYSTACK - DAY

Toffee curls up in the hay for a nap. A red BALLOON drifts over the fence.

NARRATOR (V.O.)
But a red balloon had other plans.

Button hops out of the trailer and trots after it. Toffee snores, unaware.

EXT. FARMYARD - DAY

Toffee wakes. The trailer is empty. Under the wheelbarrow: only a sleepy cat.

NARRATOR (V.O.)
Uh oh. Where did Button go?

Splash! A duck pops up out of the water trough. Toffee jumps on the tractor and drives off.

EXT. CORNFIELD - DAY

The tractor rolls past the tall corn. DUCHESS (a bossy goose) blocks the path, honking. A straw hat in the corn turns out to be the scarecrow.

NARRATOR (V.O.)
Not the goose. And not the scarecrow!

EXT. APPLE ORCHARD - AFTERNOON

The red balloon is tangled in an apple tree. Button munches fallen apples beneath it. Toffee frees him from the string.

NARRATOR (V.O.)
There you are, Button!

Button nuzzles Toffee. Apples tumble down around them.

EXT. FARMHOUSE PORCH - SUNSET

The tractor rolls home, the trailer full of apples. Toffee and Button share an apple on the porch. The balloon floats away into the pink sky.

NARRATOR (V.O.)
And that was Toffee's big tractor day.
FOUNTAIN;

    /** Sequences → scene numbers. */
    private const SEQUENCES = [
        ['Sequence 01 · Morning on the farm', ['1', '2'], 'The ride, the haystack nap, and the balloon that starts it all.'],
        ['Sequence 02 · The search', ['3', '4'], 'Toffee searches the farmyard and the cornfield.'],
        ['Sequence 03 · Found!', ['5', '6'], 'The orchard reunion and the ride home at sunset.'],
    ];

    /** [scene, shot, clip, framing, movement, seconds, characters, narration, action] — 21 shots, 120 s. */
    private const SHOTS = [
        ['1', '1', 'sc01-sh01', 'ws', 'tracking', 6, ['TOFFEE', 'BUTTON'], 'On Sunny Hill Farm, every morning starts with a ride.', 'Sunrise over Sunny Hill Farm; the little red tractor putters down the track between sunflowers.'],
        ['1', '2', 'sc01-sh02', 'ms', 'tracking', 5, ['TOFFEE', 'BUTTON'], null, 'Toffee steers the tractor in his straw hat; Button rides in the trailer.'],
        ['1', '3', 'sc01-sh03', 'cu', 'static', 4, ['BUTTON'], null, 'Button sniffs a sunflower and sneezes.'],
        ['1', '4', 'sc01-sh04', 'ws', 'static', 5, ['TOFFEE', 'BUTTON'], null, 'The tractor stops beside the big haystack.'],
        ['2', '1', 'sc02-sh01', 'ms', 'static', 6, ['TOFFEE'], null, 'Toffee curls up in the hay for a nap.'],
        ['2', '2', 'sc02-sh02', 'ms', 'pan', 5, ['BUTTON'], 'But a red balloon had other plans.', 'A red balloon drifts over the fence; Button watches it.'],
        ['2', '3', 'sc02-sh03', 'ws', 'static', 6, ['BUTTON'], null, 'Button hops out of the trailer and trots after the balloon.'],
        ['2', '4', 'sc02-sh04', 'cu', 'static', 5, ['TOFFEE'], null, 'Toffee snores, unaware.'],
        ['3', '1', 'sc03-sh01', 'ms', 'static', 6, ['TOFFEE'], 'Uh oh. Where did Button go?', 'Toffee wakes up and finds the trailer empty.'],
        ['3', '2', 'sc03-sh02', 'ms', 'static', 5, ['TOFFEE'], null, 'Toffee peeks under the wheelbarrow: only a sleepy cat.'],
        ['3', '3', 'sc03-sh03', 'ms', 'static', 6, ['TOFFEE'], null, 'Splash! A duck pops up out of the water trough.'],
        ['3', '4', 'sc03-sh04', 'ws', 'tracking', 5, ['TOFFEE'], null, 'Toffee jumps on the tractor and drives off to search.'],
        ['4', '1', 'sc04-sh01', 'ws', 'tracking', 6, ['TOFFEE'], null, 'The tractor rolls past the tall cornfield.'],
        ['4', '2', 'sc04-sh02', 'ms', 'static', 6, ['TOFFEE', 'DUCHESS'], null, 'Duchess the goose blocks the path, honking.'],
        ['4', '3', 'sc04-sh03', 'ms', 'dolly_in', 6, ['TOFFEE'], 'Not the goose. And not the scarecrow!', 'A straw hat in the corn: only the scarecrow.'],
        ['5', '1', 'sc05-sh01', 'ws', 'static', 6, ['BUTTON'], null, 'The red balloon is tangled in an apple tree; Button munches apples below.'],
        ['5', '2', 'sc05-sh02', 'ms', 'static', 6, ['TOFFEE', 'BUTTON'], 'There you are, Button!', 'Toffee frees Button from the balloon string.'],
        ['5', '3', 'sc05-sh03', 'cu', 'static', 6, ['TOFFEE', 'BUTTON'], null, 'Button nuzzles Toffee; apples tumble down.'],
        ['6', '1', 'sc06-sh01', 'ws', 'tracking', 7, ['TOFFEE', 'BUTTON'], null, 'The tractor rolls home at sunset, trailer full of apples.'],
        ['6', '2', 'sc06-sh02', 'ms', 'static', 6, ['TOFFEE', 'BUTTON'], null, 'Toffee and Button share an apple on the porch.'],
        ['6', '3', 'sc06-sh03', 'ws', 'crane', 7, [], "And that was Toffee's big tractor day.", 'The balloon floats away into the pink sky.'],
    ];

    private const TOPAZ = 'fal-ai/topaz/upscale/video';

    private User $user;

    public function run(): void
    {
        $this->user = User::firstOrCreate(['email' => 'demo@cgstudio.test'], ['name' => 'Demo User', 'password' => bcrypt('password')]);
        if ($this->user->projects()->where('title', self::TITLE)->exists()) {
            $this->command?->warn(self::TITLE.' already exists — skipped.');

            return;
        }
        $dir = database_path('seeders/demo/farm');
        if (! is_file("{$dir}/sc01-sh01.mp4")) {
            $this->command?->warn("Demo media missing in {$dir} — skipped.");

            return;
        }
        Auth::setUser($this->user);
        $tmp = storage_path('app/demo-farm-tmp-'.uniqid());
        File::ensureDirectoryExists($tmp);
        // Services move uploaded files, so every upload works on a temporary copy.
        $file = function (string $rel, string $name) use ($dir, $tmp) {
            $copy = $tmp.'/'.uniqid().'-'.basename($rel);
            File::copy("{$dir}/{$rel}", $copy);

            return new UploadedFile($copy, $name, null, null, true);
        };

        try {
            $project = $this->project();
            $this->screenplay($project, $tmp);
            $this->characters($project, $file);
            $this->storyboards($project, $file);
            $shots = $this->shots($project, $file);
            $this->takes($project, $shots, $file);
            $this->post($project, $shots, $file);
        } finally {
            File::deleteDirectory($tmp);
        }

        $this->command?->info(self::TITLE.': 21 shots (2:00), narration, review notes, 2 upscale jobs (simulated), title animation and a DaVinci Resolve package — open Review & Post.');
    }

    private function preset(string $category, string $name): ?int
    {
        return Preset::whereNull('user_id')->where('category', $category)->where('name', $name)->value('id');
    }

    /* ---------------------------------------------------------------- Module 1 */

    private function project()
    {
        $p = $this->user->projects()->create([
            'title' => self::TITLE, 'type' => 'short_film', 'duration_minutes' => 2, 'primary_language' => 'en',
            'aspect_ratio' => '16:9', 'frame_rate' => 24, 'status' => 'active', 'visibility' => 'private',
            'genre_preset_id' => $this->preset('genre', 'Comedy'),
            'target_audience_preset_id' => $this->preset('target_audience', 'Children'),
            'brief_preset_id' => $this->preset('project_brief', 'Social-first video'),
            'visual_approach_preset_id' => $this->preset('visual_approach', 'Animated'),
            'target_budget_coins' => 500, 'target_delivery_date' => now()->addDays(14)->toDateString(),
        ]);
        foreach (['story', 'script', 'breakdown', 'storyboard', 'shot_planning'] as $stage) {
            $p->stages()->where('stage', $stage)->update(['status' => 'approved', 'approved_at' => now()]);
        }

        return $p;
    }

    /* ---------------------------------------------------------------- Module 2 */

    private function screenplay($project, string $tmp): void
    {
        $path = "{$tmp}/toffee.fountain";
        file_put_contents($path, self::SCRIPT);
        $script = app(AssetService::class)->createFromUpload($project, $project->folders()->whereNull('parent_id')->where('code', 'SCR')->firstOrFail(),
            new UploadedFile($path, "Toffee's Big Tractor Day - Draft 2.fountain", null, null, true), $this->user);
        $script->update(['title' => "Toffee's Big Tractor Day — Draft 2", 'tags' => ['screenplay', 'kids', 'farm']]);
        $analysis = ScreenplayAnalysis::create([
            'project_id' => $project->id, 'asset_id' => $script->id, 'asset_version_id' => $script->current_version_id,
            'user_id' => $this->user->id, 'method' => 'rules', 'status' => 'queued',
            'settings' => ['numbering' => 'script', 'caps_props' => true, 'keyword_props' => true, 'continuity' => true],
        ]);
        app(ScreenplayAnalysisService::class)->run($analysis);
        app(AnalysisApprovalService::class)->approve($analysis->fresh(), $this->user);
        $project->unsetRelation('approvedAnalysis');
        $project->refresh();
    }

    /* ---------------------------------------------------------------- Module 3 */

    private function characters($project, callable $file): void
    {
        $cs = app(CharacterService::class);
        $cs->importFromAnalysis($project);
        // The rule-based breakdown only finds speaking or "NAME (age)" characters; add the animal heroes by hand.
        foreach (['Toffee' => 'lead', 'Button' => 'lead', 'Duchess' => 'supporting'] as $name => $role) {
            if (! $project->characters()->whereRaw('LOWER(name) = ?', [strtolower($name)])->exists()) {
                $cs->create($project, $name, $role);
            }
        }
        $profiles = [
            'Toffee' => ['puppy', 'Brave, cheerful, a bit sleepy. Drives the little red tractor.', 'Golden puppy, floppy brown ears, big dark eyes, straw hat with a red band.', 'Straw hat with a red band', 'toffee'],
            'Button' => ['goat kid', 'Curious and easily distracted — follows anything shiny or red.', 'Small white goat kid with one brown patch, little horns, pink nose.', 'No costume', 'button'],
            'Duchess' => ['goose', 'Bossy, loud, guards the cornfield path.', 'Big white goose, orange beak and feet.', 'No costume', 'duchess'],
        ];
        foreach ($project->characters()->get() as $c) {
            $key = collect(array_keys($profiles))->first(fn ($n) => strcasecmp($n, $c->name) === 0);
            if ($key) {
                [$age, $personality, $appearance, $wardrobe, $portrait] = $profiles[$key];
                $c->update(['age_range' => $age, 'personality' => $personality, 'appearance' => $appearance]);
                $look = $c->looks()->where('is_default', true)->first();
                $look?->update(['name' => 'Farm day', 'wardrobe' => $wardrobe]);
                $cs->upload($c, $file("portraits/{$portrait}.png", "{$key} - character sheet.png"), 'portrait_front', $look, false, $this->user);
                if ($look) {
                    $cs->approveLook($look->fresh(), $this->user);
                }
                $cs->setStatus($c->fresh(), 'approved', $this->user);
            }
            if (strcasecmp($c->name, 'Narrator') === 0) {
                $c->update(['personality' => 'Warm storyteller voice for young children.', 'appearance' => 'Voice only (V.O.).']);
                app(GenerationService::class)->setCharacterVoice($c->fresh(), ['model' => 'fal-ai/minimax/speech-02-hd', 'voice_id' => 'Wise_Woman', 'speed' => 0.95, 'pitch' => 0, 'emotion' => 'happy']);
                // Voice only: stays a draft character (approval needs a main reference image).
            }
        }
    }

    /* ---------------------------------------------------------------- Module 4 */

    private function storyboards($project, callable $file): void
    {
        $sb = app(StoryboardService::class);
        $scenes = $project->approvedAnalysis->scenes()->get()->keyBy('number');
        foreach (self::SEQUENCES as [$name, $sceneNumbers, $description]) {
            $board = $sb->createFromBreakdown($project, $name, $sceneNumbers, false);
            $board->update(['description' => $description]);
            $pos = 0;
            foreach (self::SHOTS as [$sc, $sh, $clip, $framing, $move, $secs, $chars, $narration, $action]) {
                if (! in_array($sc, $sceneNumbers, true)) {
                    continue;
                }
                $scene = $scenes->get($sc);
                $panel = $board->panels()->create([
                    'project_id' => $project->id, 'analysis_scene_id' => $scene?->id, 'scene_number' => $sc, 'shot_number' => $sh, 'position' => ++$pos,
                    'framing' => $framing, 'angle' => 'eye', 'movement' => $move, 'action' => $action, 'characters' => $chars,
                    'location' => $scene?->location, 'time_of_day' => $scene?->time_of_day, 'duration_seconds' => $secs,
                    'dialogue' => $narration ? "NARRATOR: {$narration}" : null,
                ]);
                $sb->setImage($panel, $file("frames/{$clip}-start.png", "{$clip}-board.png"), $this->user, 'Storyboard frame (demo render)');
                $sb->setStatus($panel->fresh(), 'approved');
            }
            $sb->approveBoard($board->fresh(), $this->user);
        }
    }

    /* ---------------------------------------------------------------- Module 5 */

    private function shots($project, callable $file): array
    {
        $ss = app(ShotService::class);
        $ss->importFromStoryboards($project);
        $out = [];
        foreach (self::SHOTS as [$sc, $sh, $clip, $framing, $move, $secs]) {
            $shot = $project->shots()->where('scene_number', $sc)->where('shot_number', $sh)->firstOrFail();
            $tod = $shot->time_of_day;
            $ss->update($shot, ['purpose' => $sh === '1' ? 'Establish the location' : 'Show the action', 'subject' => $shot->characters[0] ?? 'The balloon',
                'director_notes' => 'Bright, soft, storybook colours. Keep the action readable for small children.']);
            $ss->saveCameraPath($shot->fresh(), ShotDefaults::cameraPath($move === 'static' ? 'static' : $move, ShotDefaults::distanceFor($framing), $secs) + ['notes' => '']);
            $ss->saveLighting($shot->fresh(), ShotDefaults::lightingPreset(in_array($tod, ['MORNING', 'SUNSET'], true) ? 'golden' : 'daylight'));
            foreach (['start', 'end'] as $w) {
                $ss->setFrame($shot->fresh(), $w, $file("frames/{$clip}-{$w}.png", "{$clip}-{$w}.png"), $this->user, 'Frame (demo render)');
                $ss->setFrameStatus($shot->fresh(), $w, 'approved');
            }
            $ss->setStatus($shot->fresh(), 'approved');
            $out[$clip] = $shot->fresh();
        }

        // Optional bridge shot between Sequence 02 and Sequence 03 (rising over the corn toward the orchard).
        $pair = $ss->boundaries($project)->first(fn ($b) => str_contains($b['from']->name, 'Sequence 02'));
        if ($pair) {
            $bridge = $ss->saveBridge($project, $pair['from']->id, $pair['to']->id, ['mode' => 'bridge', 'duration_seconds' => 3, 'continuity' => ['camera', 'geography', 'lighting'],
                'notes' => 'Camera rises over the corn and drifts toward the orchard, where the red balloon is caught in a tree.'], true);
            $gs = app(GenerationService::class);
            $asset = $gs->storeBridgeVideo($bridge->fresh(), $file('bridge-02-03.mp4', 'bridge-02-03.mp4'), $this->user, 'Demo placeholder bridge take (cartoon render, no AI)');
            $gs->review($asset->fresh(), 'approved');
        }

        return $out;
    }

    /* ---------------------------------------------------------------- Module 6 */

    private function takes($project, array $shots, callable $file): void
    {
        $gs = app(GenerationService::class);
        $rv = app(ReviewService::class);
        $note = 'Demo placeholder take (cartoon render 854×480 H.264, no AI)';
        foreach ($shots as $clip => $shot) {
            if (in_array($clip, ['sc02-sh03', 'sc06-sh03'], true)) {
                continue;
            }
            $asset = $gs->storeShotVideo($shot->fresh(), $file("{$clip}.mp4", "{$clip}.mp4"), $this->user, $note);
            if ($clip === 'sc04-sh02') {
                $gs->review($asset->fresh(), 'under_review'); // left for review on purpose
            } else {
                $rv->decide($shot->fresh(), $this->user, 'approved');
            }
        }

        // SC02/SH03: v1 rejected with a note, v2 approved.
        $s = $shots['sc02-sh03'];
        $gs->storeShotVideo($s->fresh(), $file('sc02-sh03-v1.mp4', 'sc02-sh03-v1.mp4'), $this->user, $note.' — take 1');
        $rv->comment($s->fresh(), $this->user, ['body' => 'Button leaves on the wrong side — he must follow the balloon to the right.', 'timecode' => 2.5, 'kind' => 'changes']);
        $rv->decide($s->fresh(), $this->user, 'rejected', 'Wrong screen direction.');
        $gs->storeShotVideo($s->fresh(), $file('sc02-sh03.mp4', 'sc02-sh03.mp4'), $this->user, $note.' — take 2');
        $rv->decide($s->fresh(), $this->user, 'approved', 'Direction fixed.');
        $s->reviewComments()->where('kind', 'changes')->update(['resolved_at' => now()]);

        // SC06/SH03: v1 approved, then a new take v2 waits for review (v1 stays the approved take).
        $s = $shots['sc06-sh03'];
        $gs->storeShotVideo($s->fresh(), $file('sc06-sh03-v1.mp4', 'sc06-sh03-v1.mp4'), $this->user, $note.' — take 1');
        $rv->decide($s->fresh(), $this->user, 'approved', 'Good enough for the first cut.');
        $rv->comment($s->fresh(), $this->user, ['body' => 'The balloon leaves too fast — let it drift for the whole shot.', 'timecode' => 1.5, 'kind' => 'changes']);
        $gs->storeShotVideo($s->fresh(), $file('sc06-sh03.mp4', 'sc06-sh03.mp4'), $this->user, $note.' — take 2 (slower balloon)');

        // SC04/SH02: open note on the take under review.
        $rv->comment($shots['sc04-sh02']->fresh(), $this->user, ['body' => 'The HONK! text pops in too early — wait for the beak to open.', 'timecode' => 1.2, 'kind' => 'changes']);

        // Narration: one track per shot with a line, recorded with Windows text-to-speech (placeholder for AI voice).
        foreach ($shots as $clip => $shot) {
            $gs->syncTracks($shot->fresh());
            foreach ($shot->fresh()->audioTracks()->whereRaw('UPPER(character_name) = ?', ['NARRATOR'])->get() as $t) {
                $wav = "audio/narrator-{$clip}.wav";
                if (is_file(database_path("seeders/demo/farm/{$wav}"))) {
                    $t->update(['offset_seconds' => 0.5]);
                    $a = $gs->storeTrackAudio($t->fresh(), $file($wav, "narrator-{$clip}.wav"), $this->user, 'Demo narration (Windows text-to-speech placeholder, no AI)');
                    $gs->review($a->fresh(), 'approved');
                }
            }
        }
    }

    /* ---------------------------------------------------------------- Module 7 */

    private function post($project, array $shots, callable $file): void
    {
        $up = app(UpscaleService::class);
        $timeline = app(Timeline::class);
        $settings = ['model' => self::TOPAZ, 'target' => '1080', 'enhancer' => 'Gaia CG', 'fps' => null, 'fps_choice' => '', 'demo' => true];

        // Job 1 — Sequence 01 upscaled to 1080p (simulated: masters are 1080p renders; nothing sent to fal.ai).
        $seq1 = $project->storyboards()->where('name', 'like', 'Sequence 01%')->first();
        $ref = ['storyboard_id' => $seq1->id];
        $plan = $up->plan($project, 'sequence', $ref, $settings);
        $job = UpscaleJob::create([
            'project_id' => $project->id, 'user_id' => $this->user->id, 'scope' => 'sequence', 'scope_ref' => $ref, 'scope_label' => $timeline->label($project, 'sequence', $ref),
            'model' => self::TOPAZ, 'settings' => $settings, 'status' => 'running', 'items_total' => count($plan['rows']), 'seconds_total' => $plan['seconds'],
            'estimated_cost' => (float) $plan['cost'], 'started_at' => now()->subMinutes(12), 'heartbeat_at' => now()->subMinutes(2),
        ]);
        foreach ($plan['rows'] as $i => $r) {
            $item = $job->items()->create([
                'project_id' => $project->id, 'position' => $i + 1, 'subject_type' => $r['model']::class, 'subject_id' => $r['model']->id, 'label' => $r['label'],
                'source_asset_id' => $r['model']->video_asset_id, 'source_version_id' => $r['version']?->id, 'duration_seconds' => $r['seconds'],
                'source_height' => $r['height'], 'upscale_factor' => $r['factor'], 'status' => $r['skip'] ? 'skipped' : 'running', 'attempts' => $r['skip'] ? 0 : 1,
                'estimated_cost' => $r['skip'] ? null : $r['cost'], 'error' => $r['skip'], 'started_at' => now()->subMinutes(10),
            ]);
            $clip = array_search($r['model']->id, collect($shots)->map->id->all(), true);
            if (! $r['skip'] && $clip && is_file(database_path("seeders/demo/farm/masters/{$clip}-1080p.mp4"))) {
                $up->storeMaster($item, $file("masters/{$clip}-1080p.mp4", "{$clip}-master.mp4"), $this->user,
                    'DEMO master: 1080p render of the same shot (simulated upscale — nothing was sent to fal.ai)');
            }
        }
        $up->refreshCounts($job);
        $job->update(['status' => 'completed', 'finished_at' => now()->subMinute(), 'heartbeat_at' => now()->subMinute()]);
        Activity::log($project, 'upscale.finished', "Upscale #{$job->id} (demo, simulated) completed: {$job->items_done} masters");

        // Job 2 — Scene SC04: two clips failed after automatic retries, one skipped (take still under review).
        $ref = ['scene' => '4'];
        $plan = $up->plan($project, 'scene', $ref, $settings);
        $job2 = UpscaleJob::create([
            'project_id' => $project->id, 'user_id' => $this->user->id, 'scope' => 'scene', 'scope_ref' => $ref, 'scope_label' => $timeline->label($project, 'scene', $ref),
            'model' => self::TOPAZ, 'settings' => $settings, 'status' => 'completed_with_errors', 'items_total' => count($plan['rows']), 'seconds_total' => $plan['seconds'],
            'estimated_cost' => (float) $plan['cost'], 'started_at' => now()->subMinutes(6), 'heartbeat_at' => now()->subMinutes(3), 'finished_at' => now()->subMinutes(3),
            'error' => 'Demo: these failures are simulated. Resume sends the failed clips to fal.ai for real (about $'.number_format((float) $plan['cost'], 2).').',
        ]);
        foreach ($plan['rows'] as $i => $r) {
            $job2->items()->create([
                'project_id' => $project->id, 'position' => $i + 1, 'subject_type' => $r['model']::class, 'subject_id' => $r['model']->id, 'label' => $r['label'],
                'source_asset_id' => $r['model']->video_asset_id, 'source_version_id' => $r['version']?->id, 'duration_seconds' => $r['seconds'],
                'source_height' => $r['height'], 'upscale_factor' => $r['factor'], 'status' => $r['skip'] ? 'skipped' : 'failed', 'attempts' => $r['skip'] ? 0 : 3,
                'estimated_cost' => $r['skip'] ? null : $r['cost'], 'finished_at' => now()->subMinutes(3),
                'error' => $r['skip'] ?: 'fal.ai had a temporary problem (HTTP 503). (Simulated in the demo — retried automatically 2×, then stopped.)',
            ]);
        }
        $up->refreshCounts($job2);

        // Title animation: opening title (demo render, approved) and an end title still to be made.
        $ts = app(TitleService::class);
        $open = $ts->save($project, ['title' => "Toffee's Big Tractor Day", 'subtitle' => 'A CG Films farm adventure', 'placement' => 'opening', 'style' => 'playful',
            'duration_seconds' => 6, 'notes' => 'Sunflowers sway behind the letters; the sun rises.']);
        $asset = $ts->storeVideo($open, $file('title-opening.mp4', 'title-opening.mp4'), $this->user, 'Demo title render (canvas animation, no AI)');
        app(GenerationService::class)->review($asset->fresh(), 'approved');
        $ts->save($project, ['title' => 'The End', 'subtitle' => 'Thanks for watching!', 'placement' => 'end', 'style' => 'storybook', 'duration_seconds' => 5, 'notes' => 'Apples and a red balloon.']);

        // DaVinci Resolve package of the whole movie (masters where ready), built here (not queued).
        $export = $project->resolveExports()->create([
            'user_id' => $this->user->id, 'scope' => 'movie', 'scope_ref' => [], 'scope_label' => 'Whole movie', 'status' => 'queued',
            'settings' => ['media' => 'master', 'include_titles' => true, 'include_audio' => true, 'size' => '1080'],
        ]);
        app(ResolveExporter::class)->build($export);
    }
}
