<?php

namespace App\Services\Post;

use App\Jobs\AdvanceUpscaleJob;
use App\Jobs\RunAiGeneration;
use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\Shot;
use App\Models\UpscaleItem;
use App\Models\UpscaleJob;
use App\Models\User;
use App\Services\Ai\FalClient;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * AI upscaling (fal.ai Topaz) of approved takes at four scopes: beat, sequence, scene, movie.
 *
 * Processing design for long projects (a two-hour movie is ~1,000+ clips):
 * - a job is split internally into one item per clip (each approved take is ≤ 15–30 s), never one huge request;
 * - only a few items are in flight at once (cgstudio.upscale.concurrency); the job is "advanced" by short
 *   queue jobs, so no worker or browser is blocked;
 * - every finished item is saved immediately as a new version of the shot's master (checkpoint) — a failure
 *   later never loses it;
 * - a failed item is retried automatically (cgstudio.upscale.item_retries), then marked failed with its error;
 *   the job carries on with the other clips and ends "finished with errors" — nothing fails silently;
 * - Resume re-queues only failed / cancelled items; the watchdog resumes jobs whose worker stopped.
 */
class UpscaleService
{
    public function __construct(private Timeline $timeline, private AssetService $assets) {}

    public static function model(?string $id = null): ?array
    {
        $models = GenerationService::models('upscale_models');

        return $models[$id ?? array_key_first($models)] ?? null;
    }

    /** Price per second for an output height (Topaz tiers), with 60 fps and Gaia 2 rules. */
    public static function pricePerSecond(array $cfg, int $outHeight, string $enhancer, ?int $fps): ?float
    {
        $tier = $outHeight <= 720 ? '720' : ($outHeight <= 1080 ? '1080' : 'above');
        $p = $cfg['prices'][$tier] ?? null;
        if (! is_numeric($p)) {
            return null;
        }
        $p = (float) $p;
        if ($fps !== null && $fps >= 60) {
            $p *= 2;
        }
        if ($enhancer === 'Gaia 2') {
            $p /= 2;
        }

        return $p;
    }

    /** Normalises the user's settings (throws a readable error). */
    public function settings(Project $project, array $s): array
    {
        $id = $s['model'] ?? array_key_first(GenerationService::models('upscale_models'));
        $cfg = self::model($id) ?? throw new RuntimeException('Choose an upscaling model.');
        $target = (string) ($s['target'] ?? '1080');
        if (! isset($cfg['targets'][$target])) {
            throw new RuntimeException('Choose an output size.');
        }
        $enhancer = (string) ($s['enhancer'] ?? 'Proteus');
        if (! isset($cfg['enhancers'][$enhancer])) {
            throw new RuntimeException('Choose a Topaz model.');
        }
        $fps = match ((string) ($s['fps'] ?? '')) {
            '', 'source' => null,
            'project' => (int) $project->frame_rate,
            '60' => 60,
            default => throw new RuntimeException('Choose a frame rate.'),
        };

        return ['model' => $id, 'target' => $target, 'enhancer' => $enhancer, 'fps' => $fps, 'fps_choice' => (string) ($s['fps'] ?? '')];
    }

    /**
     * What a scope would upscale: one row per clip, with the take, length, factor and cost, or why it is skipped.
     * Reading lengths / sizes from the files is cheap (header only), so even a feature film plans quickly.
     */
    public function plan(Project $project, string $scope, array $ref, array $settings): array
    {
        $cfg = self::model($settings['model']);
        $target = (int) $settings['target'];
        $rows = [];
        foreach ($this->timeline->entries($project, $scope, $ref) as $e) {
            $m = $e['model'];
            $take = Timeline::approvedTake($m);
            $row = ['type' => $e['type'], 'model' => $m, 'label' => $e['label'], 'version' => $take, 'seconds' => null,
                'height' => null, 'height_known' => false, 'factor' => null, 'cost' => 0.0, 'skip' => null];
            if (! $take) {
                $row['skip'] = $m->videoAsset ? 'Take not approved yet' : 'No take yet';
                $rows[] = $row;

                continue;
            }
            $secs = Timeline::seconds($take) ?? $e['planned'];
            $h = Timeline::height($take);
            $row['height_known'] = $h !== null;
            $h ??= 720; // assumed when the file does not say
            if ($settings['enhancer'] === 'Gaia 2') {
                $factor = 2.0;
            } else {
                $factor = round(min($cfg['max_factor'] ?? 4, $target / max(1, $h)), 2);
            }
            $row = array_merge($row, ['seconds' => round($secs, 2), 'height' => $h]);
            if ($factor < 1.05 && $settings['fps'] === null) {
                $row['skip'] = "Already {$h}p — nothing to upscale";
                $rows[] = $row;

                continue;
            }
            $factor = max(1.0, $factor);
            $per = self::pricePerSecond($cfg, (int) round($h * $factor), $settings['enhancer'], $settings['fps']);
            $row['factor'] = $factor;
            $row['cost'] = $per === null ? null : round($secs * $per, 4);
            $rows[] = $row;
        }
        $work = collect($rows)->whereNull('skip');

        return [
            'rows' => $rows,
            'count' => $work->count(),
            'skipped' => count($rows) - $work->count(),
            'seconds' => round($work->sum('seconds'), 2),
            'cost' => $work->contains(fn ($r) => $r['cost'] === null) ? null : round($work->sum('cost'), 2),
        ];
    }

    public function start(Project $project, User $user, string $scope, array $ref, array $input): UpscaleJob
    {
        if (! FalClient::configured()) {
            throw new RuntimeException(GenerationService::offMessage());
        }
        $ref = $this->timeline->validate($project, $scope, $ref);
        $settings = $this->settings($project, $input);
        $plan = $this->plan($project, $scope, $ref, $settings);
        if ($plan['count'] === 0) {
            throw new RuntimeException('Nothing to upscale in this scope: approve takes first (Review queue).');
        }
        if ($plan['cost'] === null) {
            throw new RuntimeException('No price is set for this output size. Set FAL_PRICE_TOPAZ_* in .env.');
        }

        $job = DB::transaction(function () use ($project, $user, $scope, $ref, $settings, $plan) {
            $job = UpscaleJob::create([
                'project_id' => $project->id, 'user_id' => $user->id, 'scope' => $scope, 'scope_ref' => $ref,
                'scope_label' => $this->timeline->label($project, $scope, $ref), 'model' => $settings['model'], 'settings' => $settings,
                'status' => 'queued', 'items_total' => count($plan['rows']), 'items_skipped' => $plan['skipped'],
                'seconds_total' => $plan['seconds'], 'estimated_cost' => $plan['cost'], 'heartbeat_at' => now(),
            ]);
            foreach ($plan['rows'] as $i => $r) {
                $job->items()->create([
                    'project_id' => $project->id, 'position' => $i + 1, 'subject_type' => $r['model']::class, 'subject_id' => $r['model']->id,
                    'label' => Str::limit($r['label'], 155, ''), 'source_asset_id' => $r['model']->video_asset_id, 'source_version_id' => $r['version']?->id,
                    'duration_seconds' => $r['seconds'], 'source_height' => $r['height'], 'upscale_factor' => $r['factor'],
                    'status' => $r['skip'] ? 'skipped' : 'pending', 'error' => $r['skip'], 'estimated_cost' => $r['skip'] ? null : $r['cost'],
                ]);
            }

            return $job;
        });
        Activity::log($project, 'upscale.started', "Upscale #{$job->id} ({$job->scope_label}): {$plan['count']} clips, ".gmdate('H:i:s', (int) $plan['seconds']).', est. '.\App\Support\Coins::label($plan['cost']));
        AdvanceUpscaleJob::dispatch($job->id);

        return $job;
    }

    /**
     * Moves a job forward: reconciles items, sends the next items (up to the concurrency limit) and
     * finishes the job when nothing is left. Idempotent and safe to call any time (row lock).
     */
    public function advance(UpscaleJob $job): void
    {
        $dispatch = [];
        DB::transaction(function () use ($job, &$dispatch) {
            $job = UpscaleJob::whereKey($job->id)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['queued', 'running', 'paused'], true)) {
                return;
            }
            $this->reconcile($job);
            if ($job->status !== 'paused') {
                $inFlight = $job->items()->where('status', 'running')->count();
                $free = max(0, (int) config('cgstudio.upscale.concurrency', 3) - $inFlight);
                foreach ($job->items()->where('status', 'pending')->limit($free)->get() as $item) {
                    $dispatch[] = $this->send($job, $item);
                }
            }
            $this->refreshCounts($job);
            $left = $job->items()->whereIn('status', ['pending', 'running'])->count();
            if ($left === 0 && $job->status !== 'paused') {
                $job->update(['status' => $job->items_failed > 0 ? 'completed_with_errors' : 'completed', 'finished_at' => now(), 'heartbeat_at' => now()]);
                Activity::log($job->project, 'upscale.finished', "Upscale #{$job->id} {$job->statusLabel()}: {$job->items_done} done, {$job->items_failed} failed, {$job->items_skipped} skipped");
            } elseif ($job->status !== 'paused') {
                $job->update(['status' => 'running', 'started_at' => $job->started_at ?? now(), 'heartbeat_at' => now()]);
            } else {
                $job->update(['heartbeat_at' => now()]);
            }
        });
        foreach ($dispatch as $id) {
            RunAiGeneration::dispatch($id);
        }
    }

    /** Creates the fal.ai request for one clip (the source take is pinned when the job is created). */
    private function send(UpscaleJob $job, UpscaleItem $item): int
    {
        $s = $job->settings;
        $gen = AiGeneration::create([
            'project_id' => $job->project_id, 'user_id' => $job->user_id, 'subject_type' => UpscaleItem::class, 'subject_id' => $item->id,
            'purpose' => 'upscale', 'provider' => 'fal', 'model' => $job->model,
            'prompt' => "Upscale {$item->label} ×{$item->upscale_factor} ({$s['enhancer']})",
            'params' => ['adapter' => 'topaz', 'source_version_id' => $item->source_version_id, 'upscale_factor' => (float) $item->upscale_factor,
                'enhancer' => $s['enhancer'], 'target_fps' => $s['fps'], 'upscale_job_id' => $job->id, 'resolution' => $s['target'].'p'],
            'reference_asset_ids' => array_filter([$item->source_asset_id]), 'estimated_cost' => $item->estimated_cost, 'status' => 'queued',
            'attempt' => $item->attempts + 1,
        ]);
        $item->update(['status' => 'running', 'attempts' => $item->attempts + 1, 'ai_generation_id' => $gen->id, 'started_at' => now(), 'finished_at' => null]);

        return $gen->id;
    }

    /** Running items whose request already ended (e.g. the worker stopped in between) are settled here. */
    private function reconcile(UpscaleJob $job): void
    {
        foreach ($job->items()->where('status', 'running')->with('generation')->get() as $item) {
            $gen = $item->generation;
            if (! $gen) {
                $item->update(['status' => 'pending']);
            } elseif (! $gen->isRunning()) {
                $this->settle($item, $gen);
            }
        }
    }

    /** Called by RunAiGeneration when an upscale request ends (completed, failed or cancelled). */
    public function generationFinished(AiGeneration $gen): void
    {
        $item = $gen->subject;
        if (! $item instanceof UpscaleItem) {
            return;
        }
        DB::transaction(function () use ($item, $gen) {
            $item = UpscaleItem::whereKey($item->id)->lockForUpdate()->first();
            if ($item && $item->ai_generation_id === $gen->id && $item->status === 'running') {
                $this->settle($item, $gen);
            }
        });
        AdvanceUpscaleJob::dispatch($item->upscale_job_id);
    }

    private function settle(UpscaleItem $item, AiGeneration $gen): void
    {
        if ($gen->status === 'completed') {
            if ($item->result_version_id === null) { // storeResults normally sets this; never lose a finished result
                $item->update(['status' => 'failed', 'error' => 'fal.ai finished but no master was saved. Resume to send this clip again.', 'finished_at' => now()]);
            } elseif ($item->status !== 'completed') {
                $item->update(['status' => 'completed', 'finished_at' => now(), 'error' => null]);
            }

            return;
        }
        if ($gen->status === 'cancelled') {
            $item->update(['status' => 'cancelled', 'error' => 'Cancelled.', 'finished_at' => now()]);

            return;
        }
        $permanent = str_contains((string) $gen->error, 'content safety') || str_contains((string) $gen->error, 'API key') || str_contains((string) $gen->error, 'credit');
        if (! $permanent && $item->attempts <= (int) config('cgstudio.upscale.item_retries', 2)) {
            $item->update(['status' => 'pending', 'error' => "Attempt {$item->attempts} failed ({$gen->error}) — retrying automatically."]);
        } else {
            $item->update(['status' => 'failed', 'error' => $gen->error ?: 'Failed.', 'finished_at' => now()]);
        }
    }

    public function refreshCounts(UpscaleJob $job): void
    {
        $c = $job->items()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $job->update(['items_done' => (int) ($c['completed'] ?? 0), 'items_failed' => (int) (($c['failed'] ?? 0) + ($c['cancelled'] ?? 0)), 'items_skipped' => (int) ($c['skipped'] ?? 0)]);
    }

    public function pause(UpscaleJob $job): void
    {
        if ($job->isActive()) {
            $job->update(['status' => 'paused', 'paused_at' => now()]);
            Activity::log($job->project, 'upscale.paused', "Upscale #{$job->id} paused (clips already sent will finish and are kept)");
        }
    }

    /** Continues a paused job, or re-sends only the failed / cancelled clips of a finished one. */
    public function resume(UpscaleJob $job): void
    {
        if (! FalClient::configured()) {
            throw new RuntimeException(GenerationService::offMessage());
        }
        DB::transaction(function () use ($job) {
            $n = $job->items()->whereIn('status', ['failed', 'cancelled'])->update(['status' => 'pending', 'attempts' => 0, 'error' => null, 'finished_at' => null]);
            $this->refreshCounts($job);
            $job->update(['status' => 'queued', 'paused_at' => null, 'finished_at' => null, 'heartbeat_at' => now()]);
            Activity::log($job->project, 'upscale.resumed', "Upscale #{$job->id} resumed".($n ? " ({$n} clips sent again)" : ''));
        });
        AdvanceUpscaleJob::dispatch($job->id);
    }

    public function cancel(UpscaleJob $job, GenerationService $gens, FalClient $fal): void
    {
        if ($job->isFinished()) {
            return;
        }
        $job->update(['status' => 'cancelled', 'finished_at' => now()]);
        foreach ($job->items()->where('status', 'running')->with('generation')->get() as $item) {
            if ($item->generation?->isRunning()) {
                $gens->cancel($item->generation, $fal);
            }
            $item->update(['status' => 'cancelled', 'error' => 'Cancelled.', 'finished_at' => now()]);
        }
        $job->items()->where('status', 'pending')->update(['status' => 'cancelled', 'error' => 'Cancelled before it was sent.']);
        $this->refreshCounts($job);
        Activity::log($job->project, 'upscale.cancelled', "Upscale #{$job->id} cancelled (finished clips are kept)");
    }

    /** Resumes jobs and requests whose worker stopped (no checkpoint for a while). Run every minute. */
    public function watchdog(): int
    {
        $stale = now()->subMinutes((int) config('cgstudio.upscale.stale_minutes', 15));
        $n = 0;
        foreach (UpscaleJob::whereIn('status', ['queued', 'running'])->where(fn ($q) => $q->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', $stale))->get() as $job) {
            foreach ($job->items()->where('status', 'running')->with('generation')->get() as $item) {
                if ($item->generation?->isRunning() && $item->generation->updated_at->lt($stale)) {
                    RunAiGeneration::dispatch($item->generation->id); // continues polling the same fal.ai request
                }
            }
            $this->advance($job);
            $n++;
        }

        return $n;
    }

    /* ---------------------------------------------------------------- masters */

    public function mastersFolder(Shot|BridgeShot $m): ProjectFolder
    {
        $project = $m->project;
        $root = $project->folders()->whereNull('parent_id')->where('code', 'FIN')->firstOrFail();
        $parent = $project->folders()->firstOrCreate(['parent_id' => $root->id, 'name' => 'Upscaled masters'], ['position' => (int) $root->children()->max('position') + 1]);
        $shot = $m instanceof Shot ? $m : $m->fromShot;
        $name = $shot?->scene ? $shot->scene->folderName() : 'Scene '.($shot ? \App\Models\StoryboardPanel::pad((string) $shot->scene_number) : '00');

        return $project->folders()->firstOrCreate(['parent_id' => $parent->id, 'name' => $name], ['position' => (int) $parent->children()->max('position') + 1]);
    }

    /** Saves an upscaled file as the next version of the clip's master (approved: it is made from an approved take). */
    public function storeMaster(UpscaleItem $item, UploadedFile $file, User $user, string $note, ?AiGeneration $gen = null): Asset
    {
        $m = $item->subject;
        if (! $m instanceof Shot && ! $m instanceof BridgeShot) {
            throw new RuntimeException('The shot for this clip no longer exists.');
        }
        if ($user->storageUsedBytes() + $file->getSize() > $user->storageLimitBytes()) {
            throw new RuntimeException('Not enough storage left for the upscaled master. Free space or add storage, then resume.');
        }

        return DB::transaction(function () use ($item, $m, $file, $user, $note, $gen) {
            if ($m->masterAsset) {
                $version = $this->assets->addVersion($m->masterAsset, $file, $user, $note);
                $asset = $m->masterAsset->refresh();
            } else {
                $asset = $this->assets->createFromUpload($m->project, $this->mastersFolder($m), $file, $user);
                $shot = $m instanceof Shot ? $m : $m->fromShot;
                $asset->update([
                    'title' => Str::limit(($m instanceof Shot ? $m->code() : 'Bridge — '.$m->label()).' — Upscaled master', 150, ''),
                    'context' => 'final', 'scene_ref' => $shot?->sceneCode(), 'shot_ref' => $m instanceof Shot ? $m->shotCode() : null,
                    'tags' => ['master', 'upscaled'], 'description' => 'Upscaled master of the approved take. Every upscale is a new version.',
                ]);
                $asset->update(['base_name' => $this->assets->generateBaseName($m->project, 'video', $asset->title.' master', $asset->only('scene_ref', 'shot_ref'), $asset->id)]);
                $m->update(['master_asset_id' => $asset->id]);
                $version = $asset->currentVersion;
                $version->update(['note' => $note]);
            }
            if ($gen) {
                $version->update(['ai_generation_id' => $gen->id]);
            }
            // Made from an approved take → the master is approved with it.
            $asset->update(['status' => 'approved', 'approved_version_id' => $version->id, 'status_changed_at' => now()]);
            if ($item->source_asset_id && $item->source_asset_id !== $asset->id) {
                $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $item->source_asset_id, 'relation' => 'generated_from']);
            }
            $item->update(['status' => 'completed', 'result_asset_id' => $asset->id, 'result_version_id' => $version->id, 'finished_at' => now(), 'error' => null]);
            Activity::log($m->project, 'upscale.master', "{$item->label}: upscaled master v{$version->version} — {$note}", $asset);

            return $asset;
        });
    }
}
