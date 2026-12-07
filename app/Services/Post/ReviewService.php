<?php

namespace App\Services\Post;

use App\Models\Activity;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\ReviewComment;
use App\Models\Shot;
use App\Models\User;
use App\Services\Generation\GenerationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Review of generated takes: approve, reject, request changes / regeneration, comments at a time code. */
class ReviewService
{
    public const FILTERS = [
        'to_review' => 'To review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'no_take' => 'No take yet', 'all' => 'All',
    ];

    public function __construct(private Timeline $timeline, private GenerationService $gen) {}

    /** Shots and bridges in edit order with their take status, filtered for the queue. */
    public function queue(Project $project, string $filter = 'to_review', string $scope = 'movie', array $ref = []): Collection
    {
        $rows = $this->timeline->entries($project, $scope, $ref)->map(function ($e) {
            $a = $e['model']->videoAsset;
            $e['asset'] = $a;
            $e['state'] = ! $a ? 'no_take' : match ($a->status) { 'approved' => 'approved', 'rejected' => 'rejected', default => 'to_review' };
            $e['open_notes'] = $e['model']->reviewComments()->whereNull('resolved_at')->whereIn('kind', ['comment', 'changes', 'regenerate'])->count();

            return $e;
        });

        return $filter === 'all' ? $rows->values() : $rows->where('state', $filter)->values();
    }

    public function counts(Project $project): array
    {
        $all = $this->queue($project, 'all');

        return collect(self::FILTERS)->map(fn ($l, $k) => $k === 'all' ? $all->count() : $all->where('state', $k)->count())->all();
    }

    public function comment(Shot|BridgeShot $m, User $user, array $d): ReviewComment
    {
        $d = Validator::make($d, [
            'body' => ['required', 'string', 'max:2000'],
            'timecode' => ['nullable', 'numeric', 'min:0', 'max:36000'],
            'kind' => ['nullable', Rule::in(['comment', 'changes', 'regenerate'])],
        ], [], ['body' => 'comment'])->validate();
        $a = $m->videoAsset;
        $c = $m->reviewComments()->create([
            'project_id' => $m->project_id, 'user_id' => $user->id, 'asset_id' => $a?->id, 'asset_version_id' => $a?->current_version_id,
            'timecode_seconds' => isset($d['timecode']) && $d['timecode'] !== '' ? (float) $d['timecode'] : null,
            'kind' => $d['kind'] ?? 'comment', 'body' => trim($d['body']),
        ]);
        Activity::log($m->project, 'review.comment', $this->label($m).': '.$c->kindLabel().($c->timecode() ? ' at '.$c->timecode() : '').' — '.$c->body, $a);

        return $c;
    }

    /** approved | rejected | under_review — on the current take, with an optional note kept in the history. */
    public function decide(Shot|BridgeShot $m, User $user, string $status, ?string $note = null): void
    {
        $a = $m->videoAsset;
        if (! $a || ! $a->current_version_id) {
            throw new RuntimeException('There is no take to review yet.');
        }
        if (! in_array($status, ['approved', 'rejected', 'under_review'], true)) {
            throw new RuntimeException('Unknown decision.');
        }
        $this->gen->review($a, $status);
        if ($status !== 'under_review') {
            $m->reviewComments()->create([
                'project_id' => $m->project_id, 'user_id' => $user->id, 'asset_id' => $a->id, 'asset_version_id' => $a->current_version_id,
                'kind' => $status, 'body' => $note ? mb_substr(trim($note), 0, 2000) : null,
            ]);
        }
        Activity::log($m->project, 'review.'.$status, $this->label($m).': take v'.$a->currentVersion?->version.' '.str_replace('_', ' ', $status).($note ? " — {$note}" : ''), $a);
    }

    public function resolve(ReviewComment $c, bool $resolved = true): void
    {
        $c->update(['resolved_at' => $resolved ? now() : null]);
    }

    /** Where the user goes to make a new take. */
    public static function regenerateUrl(Shot|BridgeShot $m): string
    {
        return $m instanceof Shot
            ? route('generation.shot', [$m->project_id, $m, 'tab' => 'video'])
            : route('shots.bridges', $m->project_id);
    }

    public function label(Shot|BridgeShot $m): string
    {
        return $m instanceof Shot ? $m->code() : 'Bridge '.$m->label();
    }
}
