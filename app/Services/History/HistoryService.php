<?php

namespace App\Services\History;

use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\AssetVersion;
use App\Models\HistoryPreference;
use App\Models\Project;
use App\Models\QuickCreation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.41 AM-017 job history. Personal (Quick Creation) and project histories are separate scopes.
 * Deletion only removes history records: active or pending jobs, generated assets, coin transactions and
 * audit / activity records are never touched. Asset provenance (job ID, model, provider) is copied to the
 * asset versions before a record is purged; purged job IDs are never reused (JobIds keeps its sequence).
 * Retention is rolling: eligible records older than five calendar years from creation, when auto-deletion is
 * ON (the default) for that scope. Times are stored in UTC and grouped by UTC month.
 */
class HistoryService
{
    public const TERMINAL = ['completed', 'failed', 'cancelled'];

    public const MEDIA = ['image' => 'Image', 'video' => 'Video', 'audio' => 'Audio', 'other' => 'Other'];

    public static function mediaType(string $purpose): string
    {
        return match (true) {
            in_array($purpose, ['quick_image', 'character_portrait', 'storyboard_panel', 'shot_frame', 'frame_fill'], true) => 'image',
            in_array($purpose, ['quick_video', 'shot_video', 'bridge_video', 'performance_video', 'quick_performance', 'upscale', 'title_animation', 'dialogue_lipsync', 'multicam_angle'], true) => 'video',
            in_array($purpose, ['quick_audio', 'voice_line', 'voice_clone', 'voice_test', 'voice_sts'], true) => 'audio',
            default => 'other',
        };
    }

    /** Can this user see / manage the scope? Personal: themselves. Project: the project policy (view / update). */
    public static function authorize(User $user, ?Project $project, bool $manage = false): void
    {
        if (! $project || $project->isQuick()) {
            if ($project && $project->user_id !== $user->id) {
                abort(403);
            }

            return;
        }
        abort_unless($user->can($manage ? 'update' : 'view', $project), 403);
    }

    public function query(User $user, ?Project $project): Builder
    {
        self::authorize($user, $project);
        $q = AiGeneration::query()->inHistory();
        if (! $project || $project->isQuick()) {
            return $q->where('project_id', Project::quickFor($user)->id)->where('user_id', $user->id);
        }

        return $q->where('project_id', $project->id);
    }

    /** Filters: id, month (YYYY-MM), status, type (image|video|audio|other), model. */
    public function filtered(User $user, ?Project $project, array $f): Builder
    {
        $q = $this->query($user, $project);
        if ($id = trim((string) ($f['id'] ?? ''))) {
            $q->where('display_id', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], strtoupper($id)).'%');
        }
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) ($f['month'] ?? ''), $m)) {
            $from = now()->utc()->setDate((int) $m[1], (int) $m[2], 1)->startOfDay();
            $q->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addMonthNoOverflow());
        }
        if (($s = $f['status'] ?? '') && isset(AiGeneration::STATUSES[$s])) {
            $q->where('status', $s);
        }
        if (($t = $f['type'] ?? '') && isset(self::MEDIA[$t])) {
            $purposes = collect(array_merge(array_keys(AiGeneration::PURPOSES), ['quick_image', 'quick_video', 'quick_performance', 'quick_audio', 'frame_fill',
                'dialogue_lipsync', 'multicam_angle', 'voice_clone', 'voice_test', 'voice_sts']))->filter(fn ($p) => self::mediaType($p) === $t)->values()->all();
            $q->whereIn('purpose', $purposes);
        }
        if ($model = trim((string) ($f['model'] ?? ''))) {
            $q->where('model', $model);
        }

        return $q;
    }

    /** Groups by creation year/month (UTC), newest first: 'YYYY-MM' => jobs. */
    public static function groups(Collection $jobs): Collection
    {
        return $jobs->groupBy(fn (AiGeneration $j) => $j->created_at->copy()->utc()->format('Y-m'))->sortKeysDesc();
    }

    public function autoDelete(User $user, ?Project $project): bool
    {
        return HistoryPreference::where('user_id', $user->id)->where('project_id', $this->scopeId($project))->value('auto_delete') ?? true;
    }

    public function setAutoDelete(User $user, ?Project $project, bool $on): void
    {
        self::authorize($user, $project, true);
        HistoryPreference::updateOrCreate(['user_id' => $user->id, 'project_id' => $this->scopeId($project)], ['auto_delete' => $on]);
        $this->log($user, $project, 'history.retention', 'Automatic history deletion '.($on ? 'ON (rolling five years)' : 'OFF'));
    }

    private function scopeId(?Project $project): ?int
    {
        return $project && ! $project->isQuick() ? $project->id : null;
    }

    /** Protected: active jobs and finished jobs whose result still waits for review. */
    public static function protected(AiGeneration $g): bool
    {
        if (! in_array($g->status, self::TERMINAL, true)) {
            return true;
        }
        $subject = $g->subject_type === QuickCreation::class ? QuickCreation::find($g->subject_id) : null;

        return $subject && in_array($subject->status, ['generating', 'pending'], true);
    }

    /** Delete All: preview (dryRun) or delete every eligible record of the scope. Returns [deleted|eligible, protected]. */
    public function deleteAll(User $user, ?Project $project, bool $dryRun = true): array
    {
        self::authorize($user, $project, true);
        $all = $this->query($user, $project)->get();
        [$protected, $eligible] = $all->partition(fn ($g) => self::protected($g));
        if ($dryRun) {
            return ['eligible' => $eligible->count(), 'protected' => $protected->count()];
        }
        $n = $this->purge($eligible);
        $this->log($user, $project, 'history.deleted', "Deleted {$n} job history record(s); {$protected->count()} active or pending job(s) kept. Media, coins and audit records are unchanged.");

        return ['deleted' => $n, 'protected' => $protected->count()];
    }

    /** Rolling retention for one scope (server re-checks age, status and scope). */
    public function retain(User $user, ?Project $project): int
    {
        if (! $this->autoDelete($user, $project)) {
            return 0;
        }
        $cutoff = now()->utc()->subYearsNoOverflow((int) config('cgstudio.history.retention_years', 5));
        $old = $this->query($user, $project)->where('created_at', '<', $cutoff)->whereIn('status', self::TERMINAL)->get()
            ->reject(fn ($g) => self::protected($g));

        return $this->purge($old);
    }

    /** Transactional purge: provenance first, then the history record is cleared (the row and its ID stay reserved). */
    public function purge(Collection $jobs): int
    {
        $n = 0;
        foreach ($jobs->chunk(200) as $chunk) {
            DB::transaction(function () use ($chunk, &$n) {
                foreach ($chunk as $g) {
                    if (self::protected($g) || $g->purged_at) {
                        continue;
                    }
                    AssetVersion::where('ai_generation_id', $g->id)->whereNull('provenance')->get()->each(fn ($v) => $v->forceFill(['provenance' => [
                        'job' => $g->display_id, 'model' => $g->model, 'provider' => $g->provider, 'created_at' => $g->created_at?->toIso8601String(),
                    ]])->saveQuietly());
                    $g->forceFill(['purged_at' => now(), 'prompt' => '', 'error' => null, 'stage_log' => null])->saveQuietly();
                    $n++;
                }
            });
        }

        return $n;
    }

    private function log(User $user, ?Project $project, string $action, string $text): void
    {
        Activity::create(['project_id' => ($project && ! $project->isQuick() ? $project : Project::quickFor($user))->id, 'user_id' => $user->id, 'action' => $action, 'description' => $text]);
    }
}
