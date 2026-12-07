<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Preset;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

/**
 * Demo data for Module 1 review: five projects, one complete production
 * ("The Last Harbour (Demo)") with assets in every folder, versions, review
 * statuses, asset links and a realistic activity history spread over two weeks.
 *
 * php artisan db:seed --class=DemoProductionSeeder
 */
class DemoProductionSeeder extends Seeder
{
    public const MAIN = 'The Last Harbour (Demo)';

    private AssetService $svc;

    private DemoMedia $media;

    private User $user;

    private Carbon $clock;

    public function run(): void
    {
        $this->user = User::firstOrCreate(['email' => 'demo@cgstudio.test'], ['name' => 'Demo User', 'password' => bcrypt('password')]);

        if ($this->user->projects()->where('title', self::MAIN)->exists()) {
            $this->command?->warn('Demo productions already exist for demo@cgstudio.test — skipped.');

            return;
        }

        Auth::setUser($this->user);
        $this->svc = app(AssetService::class);
        $tmp = storage_path('app/demo-seed-tmp');
        $this->media = new DemoMedia($tmp);
        $this->clock = now()->subDays(14)->setTime(9, 15);

        try {
            $this->lastHarbour();
            $this->northbound();
            $this->paperLanterns();
            $this->quietHour();
            $this->saltAndSmoke();
        } finally {
            Carbon::setTestNow();
            File::deleteDirectory($tmp);
        }

        $this->command?->info('Demo productions created for demo@cgstudio.test (password: password).');
    }

    // ------------------------------------------------------------------ helpers

    private function at(int $minutes = 7): void
    {
        $this->clock = $this->clock->copy()->addMinutes($minutes);
        Carbon::setTestNow($this->clock);
    }

    private function nextDay(int $hour = 9): void
    {
        $this->clock = $this->clock->copy()->addDay()->setTime($hour, rand(0, 50));
        Carbon::setTestNow($this->clock);
    }

    private function preset(string $category, string $name): ?int
    {
        return Preset::whereNull('user_id')->where('category', $category)->where('name', $name)->value('id');
    }

    private function project(array $data, array $approvedStages = []): Project
    {
        $this->at();
        $project = $this->user->projects()->create($data);
        foreach ($approvedStages as $stage) {
            $this->at(3);
            $project->stages()->where('stage', $stage)->update(['status' => 'approved', 'approved_at' => now()]);
        }

        return $project;
    }

    private function folder(Project $project, string $code, ?string $sub = null): ProjectFolder
    {
        $root = $project->folders()->whereNull('parent_id')->where('code', $code)->firstOrFail();
        if (! $sub) {
            return $root;
        }
        $f = $project->folders()->where('parent_id', $root->id)->where('name', $sub)->first();
        if (! $f) {
            $this->at(2);
            $f = $project->folders()->create(['parent_id' => $root->id, 'name' => $sub, 'position' => (int) $root->children()->max('position') + 1]);
            Activity::log($project, 'folder.created', "Created folder {$sub} in {$root->name}");
        }

        return $f;
    }

    private function file(string $path, ?string $original = null): UploadedFile
    {
        return new UploadedFile($path, $original ?? basename($path), null, null, true);
    }

    /** Upload an asset, then apply metadata and a review flow. */
    private function add(Project $p, ProjectFolder $folder, string $path, array $meta = [], array $flow = []): Asset
    {
        $this->at(rand(4, 12));
        $asset = $this->svc->createFromUpload($p, $folder, $this->file($path, $meta['original'] ?? null), $this->user);
        unset($meta['original']);

        if ($meta) {
            $this->at(2);
            $asset->update($meta);
            if (! empty($meta['scene_ref']) || ! empty($meta['shot_ref'])) {
                $asset->update(['base_name' => $this->svc->generateBaseName($p, $asset->type, $asset->original_filename, $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
            }
            Activity::log($p, 'asset.updated', "Updated details of {$asset->title}", $asset);
        }

        foreach ($flow as $step) {
            $this->step($asset, $step);
        }

        return $asset->refresh();
    }

    private function step(Asset $asset, array|string $step): void
    {
        $this->at(rand(10, 90));
        if (is_string($step)) {
            match ($step) {
                'review' => $this->svc->changeStatus($asset, 'under_review'),
                'approve' => $this->svc->changeStatus($asset, 'approved'),
                'reject' => $this->svc->changeStatus($asset, 'rejected'),
                'draft' => $this->svc->changeStatus($asset, 'draft'),
                'processing' => $this->processing($asset),
                'day' => $this->nextDay(rand(9, 16)),
            };

            return;
        }
        // ['version' => path, 'name' => original filename, 'note' => ...]
        $this->svc->addVersion($asset, $this->file($step['version'], $step['name'] ?? null), $this->user, $step['note'] ?? null);
        $asset->refresh();
    }

    private function processing(Asset $asset): void
    {
        $asset->update(['status' => 'processing', 'status_changed_at' => now()]);
        Activity::log($asset->project, 'asset.status', "{$asset->title}: AI generation job started (demo — no provider connected)", $asset);
    }

    private function link(Asset $from, string $relation, Asset $to): void
    {
        $this->at(2);
        $from->outgoingLinks()->firstOrCreate(['linked_asset_id' => $to->id, 'relation' => $relation]);
        Activity::log($from->project, 'asset.linked', $from->title.' '.strtolower(Asset::RELATIONS[$relation]).' '.$to->title, $from);
    }

    private function video(string $clip, string $name): string
    {
        return $this->media->copy(database_path("seeders/demo/videos/{$clip}.webm"), $name);
    }

    // ------------------------------------------------------------------ screenplay text

    private function screenplay(int $draft): array
    {
        $title = [['gap', ''], ['gap', ''], ['gap', ''], ['gap', ''], ['gap', ''], ['gap', ''], ['gap', ''], ['gap', ''],
            ['title', 'THE LAST HARBOUR'], ['gap', ''], ['center', 'Written by'], ['center', 'Demo Writer'], ['gap', ''], ['gap', ''],
            ['center', "Draft {$draft}"], ['center', 'CG Studio demo screenplay'], ];
        $p1 = [['scene', 'EXT. HARBOUR - DUSK'],
            ['action', 'Gulls wheel over a quiet harbour. Fishing boats rock against'],
            ['action', 'weathered wooden piers. MAYA (30s), in a blue wool coat,'],
            ['action', 'steps off the last bus and stands at the edge of the water.'], ['gap', ''],
            ['action', 'She holds a folded LETTER. The paper is soft from rereading.'], ['gap', ''],
            ['char', 'MAYA'], ['dlg', 'Nothing here has changed.'], ['gap', ''],
            ['action', 'ELI (30s), coiling rope by the harbour master\'s hut, looks up.'], ['gap', ''],
            ['char', 'ELI'], ['paren', '(quietly)'], ['dlg', $draft >= 3 ? 'Except us.' : 'Everything has changed, Maya.'], ['gap', ''],
            ['action', 'Maya lowers her gaze to the letter. A distant horn sounds.'], ['gap', ''],
            ['trans', 'CUT TO:'], ];
        $p2 = [['scene', 'INT. HARBOUR CAFE - NIGHT'],
            ['action', 'Warm light. Two cups of tea go cold between them. Eli places'],
            ['action', 'the letter flat on the table and smooths it with one hand.'], ['gap', ''],
            ['char', 'ELI'], ['dlg', 'Your father wrote this the week'], ['dlg', 'before the storm.'], ['gap', ''],
            ['char', 'MAYA'], ['dlg', 'Then why did it take ten years'], ['dlg', 'to reach me?'], ['gap', ''],
            ['action', 'Eli does not answer. Outside, the tide turns.'], ['gap', ''],
            ['trans', 'FADE OUT.'], ];

        return [$title, $p1, $p2];
    }

    // ------------------------------------------------------------------ projects

    private function lastHarbour(): void
    {
        $m = $this->media;
        $p = $this->project([
            'title' => self::MAIN, 'type' => 'short_film', 'duration_minutes' => 8, 'primary_language' => 'en',
            'aspect_ratio' => '2.39:1', 'frame_rate' => 24, 'status' => 'active', 'visibility' => 'private',
            'genre_preset_id' => $this->preset('genre', 'Drama'),
            'target_audience_preset_id' => $this->preset('target_audience', 'Adults'),
            'brief_preset_id' => $this->preset('project_brief', 'Festival piece'),
            'visual_approach_preset_id' => $this->preset('visual_approach', 'Cinematic realism'),
            'target_budget_coins' => 2000, 'target_delivery_date' => now()->addDays(45)->toDateString(),
        ], ['story', 'script', 'breakdown', 'storyboard']);

        // 01 Screenplay
        $scr = $this->folder($p, 'SCR');
        $d2 = $this->add($p, $scr, $m->pdf('d2.pdf', $this->screenplay(2)),
            ['original' => 'The Last Harbour - Draft 2.pdf', 'title' => 'The Last Harbour — Draft 2', 'script_ref' => 'Draft 2', 'tags' => ['screenplay', 'locked']],
            ['review', 'approve']);
        $treatment = $this->add($p, $scr, $m->text('t.md', "# The Last Harbour — Treatment\n\nA filmmaker returns to the harbour town she left ten years ago, carrying a letter from her late father. Over one evening she and Eli, the friend she left behind, piece together why the letter never arrived.\n\nThemes: belonging, memory, reconciliation.\nTone: intimate drama, dusk palette, quiet sound design.\n"),
            ['original' => 'Treatment.md', 'title' => 'Treatment', 'tags' => ['story']], ['review', 'approve']);
        $this->nextDay();
        $d3 = $this->add($p, $scr, $m->pdf('d3.pdf', $this->screenplay(3)),
            ['original' => 'The Last Harbour - Draft 3.pdf', 'title' => 'The Last Harbour — Draft 3', 'script_ref' => 'Draft 3', 'tags' => ['screenplay', 'current'],
                'description' => 'Current working draft. v2 tightens the Scene 01 dialogue.'],
            ['review', ['version' => $m->pdf('d3b.pdf', $this->screenplay(3)), 'name' => 'The Last Harbour - Draft 3 (revised).pdf', 'note' => 'Tightened Scene 01 dialogue'], 'review']);
        $this->link($d3, 'related', $d2);
        $fountain = "Title: The Last Harbour\nDraft: 3\n\nEXT. HARBOUR - DUSK\n\nGulls wheel over a quiet harbour. MAYA (30s) steps off the last bus.\n\nMAYA\nNothing here has changed.\n\nELI\n(quietly)\nExcept us.\n\nINT. HARBOUR CAFE - NIGHT\n\nEli places the letter flat on the table.\n";
        $this->add($p, $scr, $m->text('f.fountain', $fountain), ['original' => 'the-last-harbour-draft3.fountain', 'title' => 'Draft 3 (Fountain source)', 'script_ref' => 'Draft 3']);
        $this->add($p, $this->folder($p, 'SCR', 'Script Analysis'), $m->text('b.txt', "SCENE BREAKDOWN — Draft 3 (manual, pending Module 2 analysis)\n\nSC01  EXT. HARBOUR - DUSK      Cast: Maya, Eli   Props: letter, rope   Shots: 3\nSC02  INT. HARBOUR CAFE - NIGHT  Cast: Maya, Eli   Props: letter, tea cups  Shots: 2\n\nContinuity: Maya's blue coat in both scenes; letter folded in SC01, flat in SC02.\n"),
            ['original' => 'Scene breakdown - Draft 3.txt', 'title' => 'Scene breakdown — Draft 3', 'script_ref' => 'Draft 3', 'tags' => ['breakdown', 'continuity']], ['review']);

        // 02 Characters
        $this->nextDay();
        $maya = $this->folder($p, 'CHR', 'Maya');
        $mayaOpt = ['coat' => '#2b4c7e', 'hair' => '#2a1a12', 'skin' => '#c99a78', 'longHair' => true];
        $mayaPortrait = $this->add($p, $maya, $m->image('mp1.png', 'portrait', 'Maya · portrait · v1', $mayaOpt + ['light' => 'right']),
            ['original' => 'Maya - portrait front.png', 'title' => 'Maya — portrait (front)', 'context' => 'character', 'character_ref' => 'Maya', 'tags' => ['identity', 'lead']],
            ['review', ['version' => $m->image('mp2.png', 'portrait', 'Maya · portrait · v2 · softer key', $mayaOpt + ['bg' => ['#2f3a4f', '#121721']]), 'name' => 'Maya - portrait front v2.png', 'note' => 'Softer key light, cooler background'],
                'review', ['version' => $m->image('mp3.png', 'portrait', 'Maya · portrait · v3 · approved identity', $mayaOpt + ['bg' => ['#24384a', '#0f1820']]), 'name' => 'Maya - portrait front final.png', 'note' => 'Final hair length agreed with director'],
                'review', 'approve']);
        $this->add($p, $maya, $m->image('mpl.png', 'profile', 'Maya · left profile', $mayaOpt),
            ['original' => 'Maya - profile left.png', 'title' => 'Maya — profile (left)', 'context' => 'character', 'character_ref' => 'Maya', 'tags' => ['identity']], ['review', 'approve']);
        $mayaCoat = $this->add($p, $maya, $m->image('mw.png', 'wardrobe', 'Maya · wardrobe · blue coat', $mayaOpt),
            ['original' => 'Maya - wardrobe blue coat.png', 'title' => 'Maya — wardrobe: blue coat', 'context' => 'character', 'character_ref' => 'Maya', 'tags' => ['wardrobe', 'continuity']], ['review', 'approve']);
        $this->add($p, $maya, $m->image('me.png', 'expressions', 'Maya · expression sheet', $mayaOpt),
            ['original' => 'Maya - expression sheet.png', 'title' => 'Maya — expression sheet', 'context' => 'character', 'character_ref' => 'Maya', 'tags' => ['performance']], ['review']);
        $this->link($mayaCoat, 'references', $mayaPortrait);

        $eli = $this->folder($p, 'CHR', 'Eli');
        $eliOpt = ['coat' => '#5b4a3a', 'hair' => '#3b2b20', 'skin' => '#a8785a'];
        $eliPortrait = $this->add($p, $eli, $m->image('ep1.png', 'portrait', 'Eli · portrait · v1', $eliOpt + ['bg' => ['#3a2f24', '#15110c']]),
            ['original' => 'Eli - portrait front.png', 'title' => 'Eli — portrait (front)', 'context' => 'character', 'character_ref' => 'Eli', 'tags' => ['identity'],
                'description' => 'v1 rejected: looked too young for the role. v2 awaiting review.'],
            ['review', 'reject', 'draft', ['version' => $m->image('ep2.png', 'portrait', 'Eli · portrait · v2 · older, weathered', $eliOpt + ['bg' => ['#2c2a26', '#11100e']]), 'name' => 'Eli - portrait front v2.png', 'note' => 'Older, weathered look'], 'review']);
        $this->add($p, $eli, $m->image('ew.png', 'wardrobe', 'Eli · wardrobe · work jacket', $eliOpt + ['note' => 'Waxed work jacket · rope-worn sleeves']),
            ['original' => 'Eli - wardrobe.png', 'title' => 'Eli — wardrobe: work jacket', 'context' => 'character', 'character_ref' => 'Eli', 'tags' => ['wardrobe']]);

        // 03 Storyboards
        $this->nextDay();
        $seq = $this->folder($p, 'STB', 'Sequence 01 · Return');
        $sb = [];
        foreach ([
            ['SH01', 'SC01', 'Arrival · wide · dolly in', 300, .8, 'DOLLY IN', ['review', 'approve']],
            ['SH02', 'SC01', 'Look toward water · medium · pan right', 640, 1.5, 'PAN RIGHT', ['review', 'approve']],
            ['SH03', 'SC01', 'Letter reveal · close-up · push in', 640, 2.2, 'PUSH IN', ['review']],
            ['SH04', 'SC02', 'Letter on café table · insert · static', 640, 1.2, null, []],
        ] as [$shot, $scene, $desc, $x, $s, $arrow, $flow]) {
            $sb[$shot] = $this->add($p, $seq, $m->image("sb{$shot}.png", 'storyboard', "Storyboard {$scene} / {$shot} · {$desc}", ['panel' => $shot, 'note' => $desc, 'figureX' => $x, 'figureScale' => $s, 'arrow' => $arrow]),
                ['original' => "Storyboard {$shot} - {$desc}.png", 'title' => "Storyboard {$shot} — ".explode(' · ', $desc)[0], 'context' => 'storyboard', 'scene_ref' => $scene, 'shot_ref' => $shot, 'tags' => ['sequence-01']], $flow);
        }

        // 04 Scenes & Shots
        $this->nextDay();
        $sc1 = $this->folder($p, 'SHT', 'Scene 01 · Harbour (EXT. DUSK)');
        $env = $this->add($p, $sc1, $m->image('env.jpg', 'environment', 'Harbour · environment · dusk'),
            ['original' => 'Harbour - environment dusk.jpg', 'title' => 'Harbour — environment (dusk)', 'context' => 'scene', 'scene_ref' => 'SC01', 'tags' => ['location', 'dusk']], ['review', 'approve']);
        $light = $this->add($p, $sc1, $m->image('light.png', 'lighting', 'Lighting reference · golden hour key'),
            ['original' => 'Lighting reference - golden hour.png', 'title' => 'Lighting reference — golden hour', 'context' => 'scene', 'scene_ref' => 'SC01', 'tags' => ['lighting']], ['review', 'approve']);
        $letter = $this->add($p, $sc1, $m->image('letter.png', 'prop', 'Prop · the letter'),
            ['original' => 'Prop - letter.png', 'title' => 'Prop — the letter', 'context' => 'reference', 'scene_ref' => 'SC01', 'tags' => ['prop', 'continuity']], ['review', 'approve']);
        $perf = $this->add($p, $sc1, $this->video('performance-reference-walk', 'perf.webm'),
            ['original' => 'Performance reference - walk (30s max).webm', 'title' => 'Performance reference — walk', 'context' => 'reference', 'scene_ref' => 'SC01', 'shot_ref' => 'SH01', 'character_ref' => 'Maya',
                'tags' => ['performance-capture'], 'description' => 'Calibration: 35 mm lens · camera height 1.6 m · subject distance 4 m · accuracy ±0.05 m (estimated).'],
            ['review', 'approve']);

        $frames = [];
        foreach ([
            ['SH01', 'start', 'start_frame', 260, .9, ['review', 'approve']],
            ['SH01', 'end', 'end_frame', 760, 1.1, ['review', 'approve']],
            ['SH02', 'start', 'start_frame', 600, 1.8, ['review', 'approve']],
            ['SH02', 'end', 'end_frame', 640, 1.9, ['review']],
        ] as [$shot, $side, $context, $x, $s, $flow]) {
            $frames["{$shot}-{$side}"] = $this->add($p, $sc1, $m->image("{$shot}{$side}.png", 'frame', "SC01 / {$shot} · {$side} frame", ['figureX' => $x, 'figureScale' => $s]),
                ['original' => "{$shot} {$side} frame.png", 'title' => "{$shot} — {$side} frame", 'context' => $context, 'scene_ref' => 'SC01', 'shot_ref' => $shot, 'character_ref' => 'Maya', 'tags' => ['frame']], $flow);
        }

        $this->nextDay(10);
        $v1 = $this->add($p, $sc1, $this->video('sh01-arrival', 'v1.webm'),
            ['original' => 'SH01 arrival - take 2.webm', 'title' => 'SH01 — Arrival (video take)', 'context' => 'generated_video', 'scene_ref' => 'SC01', 'shot_ref' => 'SH01', 'tags' => ['take', 'demo-video']],
            ['review', 'approve']);
        $v2 = $this->add($p, $sc1, $this->video('sh02-look-toward-water', 'v2.webm'),
            ['original' => 'SH02 look toward water - take 1.webm', 'title' => 'SH02 — Look toward water (video take)', 'context' => 'generated_video', 'scene_ref' => 'SC01', 'shot_ref' => 'SH02', 'tags' => ['take', 'demo-video']],
            ['review']);
        $v3 = $this->add($p, $sc1, $this->video('sh03-letter-reveal', 'v3.webm'),
            ['original' => 'SH03 letter reveal - draft.webm', 'title' => 'SH03 — Letter reveal (video take)', 'context' => 'generated_video', 'scene_ref' => 'SC01', 'shot_ref' => 'SH03', 'tags' => ['take', 'demo-video'],
                'description' => 'Shown as Processing to demonstrate a running generation job. No AI provider is connected yet (Module 6).'],
            ['processing']);

        $sc2 = $this->folder($p, 'SHT', 'Scene 02 · Café (INT. NIGHT)');
        $cafe = $this->add($p, $sc2, $m->image('cafe.png', 'night', 'Harbour café · environment · night'),
            ['original' => 'Cafe - environment night.png', 'title' => 'Harbour café — environment (night)', 'context' => 'scene', 'scene_ref' => 'SC02', 'tags' => ['location', 'night']], ['review']);
        $sh4 = $this->add($p, $sc2, $m->image('sh4.png', 'prop', 'SC02 / SH04 · start frame · letter on table'),
            ['original' => 'SH04 start frame.png', 'title' => 'SH04 — start frame', 'context' => 'start_frame', 'scene_ref' => 'SC02', 'shot_ref' => 'SH04', 'tags' => ['frame']]);

        // 05 Audio & Voice
        $this->nextDay(11);
        $dlg = $this->folder($p, 'AUD', 'Dialogue');
        $mayaLine = $this->add($p, $dlg, $m->wav('ml.wav', 'voice-high', 3.2, 3),
            ['original' => "Maya - line 01 'Nothing here has changed'.wav", 'title' => 'Maya — line 01 “Nothing here has changed.”', 'context' => 'audio', 'scene_ref' => 'SC01', 'shot_ref' => 'SH02', 'character_ref' => 'Maya', 'tags' => ['dialogue', 'en'],
                'description' => 'Synthetic placeholder audio (not a real voice). Emotion: reflective · delivery: soft.'],
            ['review', 'approve']);
        $eliLine = $this->add($p, $dlg, $m->wav('el.wav', 'voice-low', 2.4, 7),
            ['original' => "Eli - line 02 'Except us'.wav", 'title' => 'Eli — line 02 “Except us.”', 'context' => 'audio', 'scene_ref' => 'SC01', 'shot_ref' => 'SH02', 'character_ref' => 'Eli', 'tags' => ['dialogue', 'en'],
                'description' => 'Synthetic placeholder audio. Emotion: sad · delivery: quiet.'],
            ['review', ['version' => $m->wav('el2.wav', 'voice-low', 2.0, 11), 'name' => "Eli - line 02 'Except us' (alt take).wav", 'note' => 'Alternate take, slower pace'], 'review']);
        $amb = $this->add($p, $this->folder($p, 'AUD', 'Ambience & SFX'), $m->wav('amb.wav', 'ambience', 8, 5),
            ['original' => 'Harbour ambience - dusk.wav', 'title' => 'Harbour ambience — dusk', 'context' => 'audio', 'scene_ref' => 'SC01', 'tags' => ['ambience', 'loop']], ['review', 'approve']);
        $this->add($p, $this->folder($p, 'AUD', 'Ambience & SFX'), $m->wav('fs.wav', 'footsteps', 4, 9),
            ['original' => 'Footsteps on wooden pier.wav', 'title' => 'Footsteps on wooden pier', 'context' => 'audio', 'scene_ref' => 'SC01', 'shot_ref' => 'SH01', 'tags' => ['foley'],
                'description' => 'Rejected: rhythm too fast for the walk in SH01.'],
            ['review', 'reject']);
        $this->add($p, $this->folder($p, 'AUD', 'Music'), $m->wav('mu.wav', 'music', 8, 2),
            ['original' => 'Score cue 1M1 - Return.wav', 'title' => 'Score cue 1M1 — “Return”', 'context' => 'audio', 'tags' => ['score', 'temp']]);

        // 06 Final Production
        $this->nextDay(14);
        $fin = $this->folder($p, 'FIN');
        $title = $this->add($p, $fin, $this->video('title-animation', 'ti.webm'),
            ['original' => 'Title animation - The Last Harbour.webm', 'title' => 'Title animation — The Last Harbour', 'context' => 'final', 'tags' => ['titles']],
            ['review', ['version' => $this->video('title-animation', 'ti2.webm'), 'name' => 'Title animation v2.webm', 'note' => 'Gold rule timing adjusted'], 'review', 'approve']);
        $master = $this->add($p, $fin, $this->video('sh01-arrival', 'up.webm'),
            ['original' => 'SH01 arrival - upscaled master.webm', 'title' => 'SH01 — upscaled master', 'context' => 'final', 'scene_ref' => 'SC01', 'shot_ref' => 'SH01', 'tags' => ['master', 'upscaled'],
                'description' => 'Demo copy of the approved take. Real upscaling arrives with Module 7.'],
            ['review', 'approve']);
        $this->add($p, $fin, $m->pdf('ds.pdf', [[['title', 'DELIVERY SPECIFICATION'], ['gap', ''], ['action', 'Project: The Last Harbour (demo)'], ['action', 'Aspect ratio: 2.39:1   Frame rate: 24 fps'],
            ['action', 'Master: ProRes 422 HQ, 3840 x 1606'], ['action', 'Audio: 48 kHz 24-bit stereo + stems'], ['action', 'Captions: EN, FR, HT, ES (SRT)'],
            ['action', 'Transitions: handled in DaVinci Resolve'], ['gap', ''], ['action', 'Status: draft - confirm with distributor']]]),
            ['original' => 'Delivery specification.pdf', 'title' => 'Delivery specification', 'context' => 'final', 'tags' => ['delivery']]);

        // Relationships: storyboard → frames → video → master, plus references and audio.
        $this->link($sb['SH01'], 'storyboard_for', $frames['SH01-start']);
        $this->link($sb['SH01'], 'storyboard_for', $frames['SH01-end']);
        $this->link($sb['SH02'], 'storyboard_for', $frames['SH02-start']);
        $this->link($sb['SH02'], 'storyboard_for', $frames['SH02-end']);
        $this->link($sb['SH04'], 'storyboard_for', $sh4);
        $this->link($frames['SH01-start'], 'references', $mayaPortrait);
        $this->link($frames['SH01-start'], 'references', $env);
        $this->link($frames['SH01-start'], 'references', $light);
        $this->link($frames['SH01-start'], 'start_frame_of', $v1);
        $this->link($frames['SH01-end'], 'end_frame_of', $v1);
        $this->link($frames['SH02-start'], 'start_frame_of', $v2);
        $this->link($frames['SH02-end'], 'end_frame_of', $v2);
        $this->link($v1, 'generated_from', $perf);
        $this->link($v3, 'generated_from', $sb['SH03']);
        $this->link($sb['SH03'], 'references', $letter);
        $this->link($sh4, 'references', $cafe);
        $this->link($mayaLine, 'audio_for', $v2);
        $this->link($eliLine, 'audio_for', $v2);
        $this->link($amb, 'audio_for', $v1);
        $this->link($master, 'generated_from', $v1);
        $this->link($title, 'related', $master);
    }

    private function northbound(): void
    {
        $this->nextDay(9);
        $m = $this->media;
        $p = $this->project([
            'title' => 'Northbound (Demo)', 'type' => 'feature_film', 'duration_minutes' => 96, 'primary_language' => 'fr',
            'aspect_ratio' => '16:9', 'frame_rate' => 24, 'status' => 'active',
            'genre_preset_id' => $this->preset('genre', 'Thriller'), 'visual_approach_preset_id' => $this->preset('visual_approach', 'Film noir'),
            'target_budget_coins' => 12000, 'target_delivery_date' => now()->addMonths(5)->toDateString(),
        ], ['story']);
        $this->add($p, $this->folder($p, 'SCR'), $m->pdf('nb.pdf', [[['title', 'NORTHBOUND'], ['gap', ''], ['center', 'First draft'], ['gap', ''],
            ['scene', 'EXT. HIGHWAY 20 - NIGHT'], ['action', 'Headlights cut through falling snow. A lone bus heads north.']]]),
            ['original' => 'Northbound - first draft.pdf', 'title' => 'Northbound — first draft', 'script_ref' => 'Draft 1'], ['review']);
        $this->add($p, $this->folder($p, 'CHR'), $m->image('nb1.png', 'portrait', 'Lucie · portrait', ['coat' => '#3d3d3d', 'hair' => '#c9a26b', 'skin' => '#e0b896', 'longHair' => true]),
            ['original' => 'Lucie - portrait.png', 'title' => 'Lucie — portrait', 'context' => 'character', 'character_ref' => 'Lucie']);
        $this->add($p, $this->folder($p, 'SHT'), $m->image('nb2.jpg', 'location', 'Montréal street · location scout'),
            ['original' => 'Location scout - street.jpg', 'title' => 'Location scout — street', 'context' => 'scene', 'tags' => ['scout']], ['review', 'approve']);
        $this->add($p, $this->folder($p, 'AUD'), $m->wav('nb3.wav', 'ambience', 5, 21),
            ['original' => 'Highway wind.wav', 'title' => 'Highway wind (ambience)', 'context' => 'audio']);
    }

    private function paperLanterns(): void
    {
        $this->nextDay(10);
        $m = $this->media;
        $p = $this->project([
            'title' => 'Paper Lanterns (Demo)', 'type' => 'series_episode', 'duration_minutes' => 22, 'primary_language' => 'ht',
            'aspect_ratio' => '16:9', 'frame_rate' => 25, 'status' => 'draft',
            'genre_preset_id' => $this->preset('genre', 'Romance'), 'target_audience_preset_id' => $this->preset('target_audience', 'Family'),
            'visual_approach_preset_id' => $this->preset('visual_approach', 'Animated'),
        ]);
        $this->add($p, $this->folder($p, 'SCR'), $m->text('pl.md', "# Paper Lanterns — Episode 1 outline\n\n1. Festival preparations in the old quarter.\n2. Two families compete for the lantern prize.\n3. A storm threatens the festival night.\n"),
            ['original' => 'Episode 1 outline.md', 'title' => 'Episode 1 outline']);
        $this->add($p, $this->folder($p, 'STB'), $m->image('pl1.png', 'concept', 'Lantern festival · concept art'),
            ['original' => 'Concept - lantern festival.png', 'title' => 'Concept — lantern festival', 'context' => 'storyboard', 'tags' => ['concept']], ['review']);
    }

    private function quietHour(): void
    {
        $this->nextDay(9);
        $m = $this->media;
        $p = $this->project([
            'title' => 'The Quiet Hour (Demo)', 'type' => 'documentary', 'duration_minutes' => 45, 'primary_language' => 'es',
            'aspect_ratio' => '16:9', 'frame_rate' => 25, 'status' => 'archived',
            'genre_preset_id' => $this->preset('genre', 'Documentary'), 'visual_approach_preset_id' => $this->preset('visual_approach', 'Handheld documentary'),
        ], array_keys(Project::STAGES));
        $this->add($p, $this->folder($p, 'SCR'), $m->text('qh.txt', "Interview transcript — Señora Ruiz (excerpt)\n\n00:00:12  I opened the bakery at five every morning for forty years.\n00:00:31  The quiet hour was the best part — before the town woke up.\n"),
            ['original' => 'Interview transcript - Ruiz.txt', 'title' => 'Interview transcript — Señora Ruiz', 'tags' => ['interview']], ['review', 'approve']);
        $this->add($p, $this->folder($p, 'AUD'), $m->wav('qh.wav', 'voice-low', 4, 31),
            ['original' => 'Interview - Ruiz - room tone.wav', 'title' => 'Interview audio — Señora Ruiz', 'context' => 'audio'], ['review', 'approve']);
        $this->add($p, $this->folder($p, 'FIN'), $m->image('qh.jpg', 'location', 'The Quiet Hour · poster still'),
            ['original' => 'Poster still.jpg', 'title' => 'Poster still', 'context' => 'final'], ['review', 'approve']);
    }

    private function saltAndSmoke(): void
    {
        $this->nextDay(16);
        $this->project([
            'title' => 'Salt & Smoke (Demo)', 'type' => 'short_film', 'duration_minutes' => 12, 'primary_language' => 'en',
            'aspect_ratio' => '9:16', 'frame_rate' => 30, 'status' => 'draft',
            'genre_preset_id' => $this->preset('genre', 'Comedy'), 'brief_preset_id' => $this->preset('project_brief', 'Social-first video'),
        ]);
    }
}
