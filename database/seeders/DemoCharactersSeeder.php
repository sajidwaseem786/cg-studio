<?php

namespace Database\Seeders;

use App\Models\ScreenplayAnalysis;
use App\Models\User;
use App\Services\Characters\CharacterService;
use App\Services\Screenplay\AnalysisApprovalService;
use App\Services\Screenplay\ScreenplayAnalysisService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Module 2–3 demo: makes sure "The Last Harbour (Demo)" has an approved screenplay
 * breakdown, then builds its characters with looks, references and approvals.
 * Safe to run more than once.
 *
 * php artisan db:seed --class=DemoCharactersSeeder
 */
class DemoCharactersSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $project = $user?->projects()->where('title', DemoProductionSeeder::MAIN)->first();
        if (! $project) {
            $this->command?->warn('Demo project not found — run DemoProductionSeeder first.');

            return;
        }
        Auth::setUser($user);

        if (! $project->approvedAnalysis) {
            $script = $project->assets()->where('title', 'The Last Harbour — Draft 3')->firstOrFail();
            $analysis = ScreenplayAnalysis::create([
                'project_id' => $project->id, 'asset_id' => $script->id, 'asset_version_id' => $script->current_version_id,
                'user_id' => $user->id, 'method' => 'rules', 'status' => 'queued',
                'settings' => ['numbering' => 'script', 'caps_props' => true, 'keyword_props' => true, 'continuity' => true],
            ]);
            app(ScreenplayAnalysisService::class)->run($analysis);
            app(AnalysisApprovalService::class)->approve($analysis->fresh(), $user);
            $project->unsetRelation('approvedAnalysis');
        }

        if ($project->characters()->exists()) {
            $this->command?->warn('Demo characters already exist — skipped.');

            return;
        }

        $svc = app(CharacterService::class);
        $svc->importFromAnalysis($project);

        // Maya: full identity set, approved default look, second look for the café scene.
        $maya = $project->characters()->where('name', 'Maya')->firstOrFail();
        $maya->update([
            'age_range' => '30s',
            'personality' => 'Reserved and observant; hides feelings behind dry humour. Slow to trust, fiercely loyal once she does.',
            'appearance' => 'Slim build, long dark brown hair usually worn loose, warm skin, tired eyes.',
            'continuity_notes' => 'Always carries the folded letter in her left coat pocket.',
        ]);
        $default = $maya->looks()->where('is_default', true)->first();
        $default->update(['name' => 'Blue coat · dusk', 'wardrobe' => 'Knee-length blue wool coat with brass buttons, grey scarf, dark jeans, boots.',
            'hair' => 'Long, loose, slightly wind-blown.', 'makeup' => 'Natural, travel-worn.', 'accessories' => 'The folded letter.', 'scenes' => ['1']]);
        $cafe = $maya->looks()->create(['name' => 'Café · coat off', 'wardrobe' => 'Grey knit sweater (coat on chair back).', 'hair' => 'Tucked behind ears.',
            'accessories' => 'Letter on the table.', 'scenes' => ['2'], 'position' => 2]);
        $wardrobe = $maya->references()->where('role', 'wardrobe')->first();
        $wardrobe?->update(['character_look_id' => $default->id]);
        $svc->approveLook($default->fresh(), $user);
        $svc->setStatus($maya->fresh(), 'approved', $user);

        // Eli: portrait still under review (v1 was rejected), look not approved yet.
        $eli = $project->characters()->where('name', 'Eli')->first();
        $eli?->update([
            'age_range' => '30s',
            'personality' => 'Steady, practical, quietly hurt that Maya left.',
            'appearance' => 'Broad shoulders, short dark hair, weathered hands from harbour work.',
        ]);
        $eli?->looks()->where('is_default', true)->update(['name' => 'Harbour work', 'wardrobe' => 'Waxed work jacket, rope-worn sleeves, wool hat.']);
        if ($eli) {
            $svc->setStatus($eli, 'under_review', $user);
        }

        // A minor character added by hand (not in the dialogue).
        $master = $svc->create($project, 'Harbour Master', 'background', ['description' => 'Mentioned only: the harbour master’s hut where Eli works.']);

        $this->command?->info('Demo characters ready: Maya (approved), Eli (under review), Harbour Master (draft).');
    }
}
