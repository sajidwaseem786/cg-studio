<?php

namespace Database\Seeders;

use App\Models\AiCatalogueModel;
use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\User;
use App\Support\Admin\ModelCatalogue;
use App\Support\Admin\PriceBook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * V1.41 Runware demo (no provider call, no money): shows what the Runware integration looks like before a key
 * and a verified route exist.
 *  - Admin → Models: two Runware-only catalogue entries (Draft, disabled) and a Runware secondary route on one
 *    fal.ai image model and one fal.ai video model — all marked "not verified", so the router never uses them.
 *  - Admin → Providers: Runware job counts and today's estimated spend.
 *  - My creations → History: Runware jobs with Job IDs, stages, a failover from Runware to fal.ai and a failure.
 * Every row is tagged DEMO (catalogue note / params.demo) and the seeder skips if it already ran.
 *
 * php artisan db:seed --class=DemoRunwareSeeder
 */
class DemoRunwareSeeder extends Seeder
{
    public const TAG = 'DEMO (V1.41 Runware sample data — not verified, never routed)';

    public function run(): void
    {
        $user = User::where('email', 'demo@cgstudio.test')->first() ?? User::orderBy('id')->first();
        if (! $user || ! ModelCatalogue::ready()) {
            $this->command?->warn('No user or catalogue table — run migrations and the main seeder first.');

            return;
        }
        if (AiGeneration::where('provider', 'runware')->where('params->demo', 'runware')->exists()) {
            $this->command?->warn('Runware demo data already exists — skipped.');

            return;
        }
        PriceBook::boot();
        ModelCatalogue::sync();

        // 1) Catalogue: Runware-only models stay Draft + disabled (hidden from the Studio, never executed).
        foreach ([
            ['cg.image.runware-flux-klein-demo', 'models|runware:demo-flux-klein', 'FLUX.2 [klein] via Runware (demo)', 'image', 'bfl:flux@3-image-klein', ['text'], ['image'], null, 0.0006, 'megapixel'],
            ['cg.video.runware-video-demo', 'video_models|runware:demo-video', 'Image-to-video via Runware (demo)', 'video', 'runware:demo-video@1', ['text', 'start_frame', 'end_frame'], ['video'], ['durations' => [5, 10], 'camera_motion' => true], 0.05, 'second'],
        ] as [$canonical, $key, $label, $cat, $endpoint, $in, $out, $constraints, $cost, $unit]) {
            AiCatalogueModel::firstOrCreate(['model_key' => $key], [
                'canonical_id' => $canonical, 'label' => $label, 'category' => $cat, 'lifecycle' => 'draft', 'enabled' => false,
                'primary_provider' => 'runware', 'primary_endpoint' => $endpoint, 'inputs' => $in, 'outputs' => $out, 'constraints' => $constraints,
                'preview' => 'Sample entry showing a Runware-only model. Verify the model on runware.ai before activating it.',
                'unit_cost' => $cost, 'cost_unit' => $unit, 'verified_at' => null, 'verified_note' => self::TAG,
            ]);
        }

        // 2) A Runware secondary route on one existing image model and one video model (unverified → skipped by the router).
        $routes = [];
        foreach (['image' => 'runware:demo-image@1', 'video' => 'runware:demo-video@1'] as $cat => $endpoint) {
            $e = AiCatalogueModel::where('category', $cat)->where('primary_provider', 'fal')->whereNull('secondary_provider')->orderBy('id')->first();
            if ($e) {
                $e->update(['secondary_provider' => 'runware', 'secondary_endpoint' => $endpoint, 'verified_at' => null, 'verified_note' => self::TAG]);
                $routes[$cat] = $e;
            }
        }
        PriceBook::apply();

        // 3) Job history in the user's Quick Creation workspace.
        $ws = Project::quickFor($user);
        $img = $routes['image'] ?? null;
        $vid = $routes['video'] ?? null;
        $stages = fn (array $names, $at) => collect($names)->values()->map(fn ($s, $i) => ['stage' => $s, 'at' => $at->copy()->addSeconds($i * 7)->toIso8601String()])->all();
        $all = ['quote_confirmed', 'preparing', 'submitted', 'queued', 'generating', 'retrieving', 'saving', 'ready'];
        $jobs = [
            // completed on Runware today (shows in Admin → Providers "today")
            ['quick_image', $img?->primary_endpoint ?? 'fal-ai/flux-2-pro', 'completed', 'Rain-soaked harbour at dusk, lantern light', now()->subMinutes(40), 0.03, 0.028, $all, [
                ['provider' => 'runware', 'endpoint' => 'runware:demo-image@1', 'event' => 'routed'],
            ], null],
            // Runware refused the task → failover to fal.ai (definite refusal, not an ambiguous submission)
            ['quick_video', $vid?->primary_endpoint ?? 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 'completed', 'Slow dolly in on the keeper opening the door', now()->subHours(3), 0.35, 0.35, $all, [
                ['provider' => 'runware', 'endpoint' => 'runware:demo-video@1', 'event' => 'routed'],
                ['provider' => 'fal', 'endpoint' => $vid?->primary_endpoint ?? 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 'event' => 'failover', 'reason' => 'Runware: unsupportedModel (demo)'],
            ], null],
            // failed on Runware (coins released, nothing charged)
            ['quick_image', $img?->primary_endpoint ?? 'fal-ai/flux-2-pro', 'failed', 'Fishing boats in morning fog, wide shot', now()->subDays(2), 0.03, null, ['quote_confirmed', 'preparing', 'submitted'], [
                ['provider' => 'runware', 'endpoint' => 'runware:demo-image@1', 'event' => 'routed'],
            ], 'Runware: invalidPositivePrompt — the prompt was refused (demo). No coins were charged.'],
            // last month, so History shows two month groups
            ['quick_image', $img?->primary_endpoint ?? 'fal-ai/flux-2-pro', 'completed', 'Lighthouse silhouette against a storm', now()->subMonthNoOverflow()->subDays(3), 0.03, 0.027, $all, [
                ['provider' => 'runware', 'endpoint' => 'runware:demo-image@1', 'event' => 'routed'],
            ], null],
        ];
        foreach ($jobs as [$purpose, $model, $status, $prompt, $at, $est, $actual, $stageNames, $route, $error]) {
            $provider = collect($route)->last()['provider'];
            $g = AiGeneration::create([
                'project_id' => $ws->id, 'user_id' => $user->id, 'purpose' => $purpose, 'provider' => $provider, 'model' => $model, 'prompt' => $prompt,
                'params' => ['demo' => 'runware', 'runware_task_uuid' => (string) Str::uuid()], 'status' => $status,
                'provider_request_id' => $provider === 'runware' ? (string) Str::uuid() : 'demo-'.Str::random(10),
                'display_id' => \App\Support\JobIds::next($at), 'estimated_cost' => $est, 'provider_cost' => $actual, 'error' => $error, 'idempotency_key' => (string) Str::uuid(),
                'route_mode' => 'single', 'route_log' => array_map(fn ($r) => $r + ['at' => $at->toIso8601String()], $route),
                'stage' => end($stageNames), 'stage_log' => $stages($stageNames, $at), 'progress' => $status === 'completed' ? 100 : null,
                'coins' => \App\Support\Coins::of($est), 'coin_state' => $status === 'completed' ? 'settled' : 'released',
            ]);
            // Job IDs follow the creation month (allocated above for $at).
            $g->forceFill(['created_at' => $at, 'updated_at' => $at, 'submitted_at' => $at->copy()->addSeconds(14),
                'finished_at' => $at->copy()->addSeconds($status === 'completed' ? 58 : 20)])->save();
        }

        $this->command?->info('Runware demo data added: '.AiCatalogueModel::where('verified_note', self::TAG)->count().' catalogue entries, '.count($jobs).' jobs (no provider call).');
    }
}
