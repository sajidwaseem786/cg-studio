<?php

namespace App\Services\Workflow;

use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Character;
use App\Models\Environment;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ResolveExport;
use App\Models\ReviewComment;
use App\Models\Shot;
use App\Models\ShotAudioTrack;
use App\Models\Storyboard;
use App\Models\UpscaleItem;
use App\Models\User;
use App\Models\WorkflowCompletion;
use App\Services\Presets\PresetStack;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * V1.41.2 AM-043: one shared readiness service for the five main workflow stages. Results come from real
 * production records only (never from clicks or page visits). Requirements are evaluated per shot, so silent
 * shots do not need dialogue and shots without an end frame workflow do not need an end frame. A stage with no
 * applicable records is "not started" at 0 %, never 100 %. Previous / next menu links never call complete().
 */
class Readiness
{
    public const STAGES = [
        'story' => ['01', 'Create Story', 'screenplay.index'],
        'prepare' => ['02', 'Prepare Production', 'characters.index'],
        'direct' => ['03', 'Direct the Film', 'shots.index'],
        'generate' => ['04', 'Generate & Review', 'generation.overview'],
        'deliver' => ['05', 'Finish & Deliver', 'post.review'],
    ];

    /** Routes (menu pages) that belong to each stage — used to show "Complete stage & continue". */
    public const ROUTES = [
        'story' => ['story.index', 'screenplay.index', 'screenplay.analysis'],
        'prepare' => ['characters.index', 'characters.show', 'environments.index', 'environments.show', 'storyboards.index', 'storyboards.board'],
        'direct' => ['shots.index', 'shots.show'],
        'generate' => ['generation.overview', 'generation.index', 'generation.shot', 'generation.voices'],
        'deliver' => ['post.review', 'post.index', 'post.export', 'post.upscale', 'shots.bridges'],
    ];

    private Collection $shots;

    public function __construct(private Project $project, private ?User $user = null)
    {
        $this->shots = $project->shots()->whereNot('status', 'rejected')->orderBy('position')->get();
    }

    public static function for(Project $p, ?User $u = null): self
    {
        return new self($p, $u);
    }

    public static function stageForRoute(?string $route): ?string
    {
        foreach (self::ROUTES as $stage => $routes) {
            if (in_array($route, $routes, true)) {
                return $stage;
            }
        }

        return null;
    }

    private function link(string $route, array $params = []): ?string
    {
        return \Illuminate\Support\Facades\Route::has($route) ? route($route, array_merge([$this->project], $params)) : null;
    }

    private function check(string $id, string $label, ?bool $pass, bool $blocking = true, array $shots = [], array $assets = [], ?string $link = null, ?string $detail = null): array
    {
        return ['id' => $id, 'label' => $label, 'status' => $pass === null ? 'na' : ($pass ? 'pass' : ($blocking ? 'fail' : 'warn')),
            'blocking' => $blocking, 'missing_shot_ids' => array_values($shots), 'missing_asset_ids' => array_values($assets), 'link' => $link, 'detail' => $detail];
    }

    private function shotLink(?int $id, string $route = 'shots.show', array $q = []): ?string
    {
        return $id ? $this->link($route, array_merge(['shot' => $id], $q)) : null;
    }

    private static function approved($asset): bool
    {
        return (bool) $asset?->approved_version_id;
    }

    public function all(): array
    {
        return collect(array_keys(self::STAGES))->mapWithKeys(fn ($s) => [$s => $this->stage($s)])->all();
    }

    public function stage(string $stage): array
    {
        abort_unless(isset(self::STAGES[$stage]), 404);
        $checks = $this->{'checks'.ucfirst($stage)}();
        $applicable = array_values(array_filter($checks, fn ($c) => $c['status'] !== 'na'));
        $done = array_values(array_filter($applicable, fn ($c) => $c['status'] === 'pass'));
        $blocking = array_values(array_filter($applicable, fn ($c) => $c['status'] === 'fail'));
        $warnings = array_values(array_filter($applicable, fn ($c) => $c['status'] === 'warn'));
        $completion = WorkflowCompletion::where('project_id', $this->project->id)->where('stage', $stage)->first();
        $hasRecords = $this->hasRecords($stage);
        $percent = $hasRecords && $applicable ? (int) floor(count($done) / count($applicable) * 100) : 0;

        return [
            'stage_id' => $stage, 'number' => self::STAGES[$stage][0], 'name' => self::STAGES[$stage][1],
            'status' => $completion ? 'completed' : (! $hasRecords ? 'not_started' : ($blocking ? 'blocked' : 'ready')),
            'checks' => $checks, 'applicable' => count($applicable), 'completed' => count($done),
            'blocking_issues' => $blocking, 'warnings' => $warnings,
            'missing_asset_ids' => array_values(array_unique(array_merge(...array_map(fn ($c) => $c['missing_asset_ids'], $blocking ?: [['missing_asset_ids' => []]])))),
            'missing_shot_ids' => array_values(array_unique(array_merge(...array_map(fn ($c) => $c['missing_shot_ids'], $blocking ?: [['missing_shot_ids' => []]])))),
            'required_permission' => $stage === 'deliver' ? 'Director or Assistant Director' : 'Project editor',
            'destination' => $blocking[0]['link'] ?? $this->link(self::STAGES[$stage][2]),
            'percent' => $percent, 'completed_at' => $completion?->created_at,
        ];
    }

    private function hasRecords(string $stage): bool
    {
        return match ($stage) {
            'story' => $this->project->story() !== null || $this->project->analyses()->exists(),
            default => $this->shots->isNotEmpty(),
        };
    }

    // ------------------------------------------------------------------ 01 Create Story

    private function checksStory(): array
    {
        $p = $this->project;
        $story = $p->story();
        $storyStage = $p->stages()->where('stage', 'story')->value('status') === 'approved';
        $analysis = $p->approvedAnalysis;
        $unlinked = $analysis ? $this->shots->whereNull('analysis_scene_id')->pluck('id')->all() : [];
        $stale = $this->shots->filter(fn ($s) => $s->analysis_scene_id && $s->scene && $analysis && $s->scene->screenplay_analysis_id !== $analysis->id)->pluck('id')->all();

        return [
            $this->check('story.synopsis', 'Story and synopsis completed', $storyStage || ($story && $story->status === 'approved' && filled($story->synopsis)), true, [], [], $this->link('story.index')),
            $this->check('story.screenplay', 'Screenplay reviewed and accepted', (bool) $analysis, true, [], [], $this->link('screenplay.index')),
            $this->check('story.scenes', 'At least one scene with production shots', $this->shots->isNotEmpty(), true, [], [], $this->link('shots.index')),
            $this->check('story.relations', 'Shots are linked to scenes of the accepted screenplay', $analysis ? ! $unlinked && ! $stale : null, true,
                array_merge($unlinked, $stale), [], $this->shotLink($unlinked[0] ?? $stale[0] ?? null)),
            $this->check('story.parse', 'No blocking screenplay parsing errors', $analysis ? true : null),
        ];
    }

    // ------------------------------------------------------------------ 02 Prepare Production

    private function checksPrepare(): array
    {
        $p = $this->project;
        $names = $this->shots->flatMap(fn ($s) => $s->characters ?? [])->map(fn ($n) => mb_strtoupper(trim($n)))->filter()->unique();
        $chars = Character::where('project_id', $p->id)->with('looks')->get()->toBase()->keyBy(fn ($c) => mb_strtoupper($c->name));
        $missing = $names->reject(fn ($n) => $chars->has($n))->values();
        $needed = $chars->only($names->all());
        $unapproved = $needed->filter(fn ($c) => $c->status !== 'approved');
        $noLook = $needed->filter(fn ($c) => $c->looks->isEmpty());
        $shotsMissingChars = $this->shots->filter(fn ($s) => collect($s->characters ?? [])->map(fn ($n) => mb_strtoupper($n))->intersect($missing)->isNotEmpty())->pluck('id')->all();

        $locations = $this->shots->pluck('location')->filter()->map(fn ($l) => mb_strtoupper(trim($l)))->unique();
        $envs = Environment::where('project_id', $p->id)->with('master')->get()->toBase()->keyBy(fn ($e) => mb_strtoupper($e->name));
        $envNoMaster = $envs->only($locations->all())->reject(fn ($e) => $e->masterApproved());
        $boards = Storyboard::where('project_id', $p->id)->get();

        return [
            $this->check('prepare.characters', 'Characters used in shots exist', $names->isEmpty() ? null : $missing->isEmpty(), true, $shotsMissingChars, [], $this->link('characters.index'),
                $missing->isNotEmpty() ? 'Missing: '.$missing->implode(', ') : null),
            $this->check('prepare.approved', 'Required characters have approved versions', $needed->isEmpty() ? null : $unapproved->isEmpty(), true, [], $unapproved->pluck('id')->all(),
                $unapproved->first() ? $this->link('characters.show', ['character' => $unapproved->first()->id]) : null, $unapproved->map->label()->implode(', ') ?: null),
            $this->check('prepare.looks', 'Required character looks are assigned', $needed->isEmpty() ? null : $noLook->isEmpty(), true, [], $noLook->pluck('id')->all(),
                $noLook->first() ? $this->link('characters.show', ['character' => $noLook->first()->id]) : null),
            $this->check('prepare.environments', 'Required environment references are available', $envs->only($locations->all())->isEmpty() ? null : $envNoMaster->isEmpty(), true, [], $envNoMaster->pluck('id')->all(),
                $envNoMaster->first() ? $this->link('environments.show', ['environment' => $envNoMaster->first()->id]) : null),
            $this->check('prepare.storyboards', 'Storyboards are approved', $boards->isEmpty() ? null : $boards->every(fn ($b) => $b->status === 'approved'), true, [], [], $this->link('storyboards.index')),
        ];
    }

    // ------------------------------------------------------------------ 03 Direct the Film

    private function checksDirect(): array
    {
        $incomplete = $this->shots->filter(fn ($s) => blank($s->framing) || blank($s->movement) || ! $s->duration_seconds)->pluck('id')->all();
        $dialogueNoSpeaker = $this->shots->filter(fn ($s) => filled($s->dialogue) && empty($s->characters))->pluck('id')->all();
        $tooMany = $this->shots->filter(fn ($s) => count($s->characters ?? []) > 5 && filled($s->dialogue))->pluck('id')->all(); // I11: max 5 speakers
        $notReleased = $this->shots->reject(fn ($s) => $s->status === 'approved')->pluck('id')->all();
        $conflicted = [];
        if ($this->user && \App\Models\PresetAssignment::where('project_id', $this->project->id)->exists()) {
            $stack = app(PresetStack::class);
            foreach ($this->shots as $s) {
                if ($stack->effective($this->project, $s, $this->user)['conflicts']) {
                    $conflicted[] = $s->id;
                }
            }
        }
        $longShots = $this->shots->filter(fn ($s) => $s->duration_seconds > 30)->pluck('id')->all();

        return [
            $this->check('direct.instructions', 'Shot instructions complete (framing, movement, duration)', $this->shots->isEmpty() ? null : ! $incomplete, true, $incomplete, [], $this->shotLink($incomplete[0] ?? null, 'shots.show', ['tab' => 'camera'])),
            $this->check('direct.duration', 'Each shot is at most 30 seconds', $this->shots->isEmpty() ? null : ! $longShots, true, $longShots, [], $this->shotLink($longShots[0] ?? null)),
            $this->check('direct.conflicts', 'Mandatory preset conflicts resolved', $this->shots->isEmpty() ? null : ! $conflicted, true, $conflicted, [], $this->shotLink($conflicted[0] ?? null)),
            $this->check('direct.dialogue', 'Dialogue assignments valid (speaker set, max 5 speakers)', $this->shots->filter(fn ($s) => filled($s->dialogue))->isEmpty() ? null : ! $dialogueNoSpeaker && ! $tooMany, true,
                array_merge($dialogueNoSpeaker, $tooMany), [], $this->shotLink($dialogueNoSpeaker[0] ?? $tooMany[0] ?? null)),
            $this->check('direct.released', 'Shot instruction packages released (approved)', $this->shots->isEmpty() ? null : ! $notReleased, true, $notReleased, [], $this->shotLink($notReleased[0] ?? null)),
        ];
    }

    // ------------------------------------------------------------------ 04 Generate & Review

    private function checksGenerate(): array
    {
        $this->shots->load('startFrame', 'endFrame', 'videoAsset');
        $noStart = $this->shots->reject(fn ($s) => self::approved($s->startFrame))->pluck('id')->all();
        $withEnd = $this->shots->filter(fn ($s) => $s->end_frame_asset_id);   // an end frame only when the chosen workflow uses one
        $noEnd = $withEnd->reject(fn ($s) => self::approved($s->endFrame))->pluck('id')->all();
        $noVideo = $this->shots->reject(fn ($s) => self::approved($s->videoAsset))->pluck('id')->all();
        $speaking = $this->shots->filter(fn ($s) => filled($s->dialogue));      // silent shots need no dialogue audio
        $tracks = ShotAudioTrack::whereIn('shot_id', $speaking->pluck('id'))->with('asset')->get()->groupBy('shot_id');
        $noAudio = $speaking->filter(fn ($s) => ! ($tracks[$s->id] ?? collect())->contains(fn ($t) => self::approved($t->asset)))->pluck('id')->all();
        $lipsync = AiGeneration::where('project_id', $this->project->id)->where('subject_type', Shot::class)->where('model', 'like', '%lipsync%')->get();
        $lipOpen = $lipsync->reject(fn ($g) => $g->status === 'completed')->pluck('subject_id')->unique()->all();
        $issues = ReviewComment::where('project_id', $this->project->id)->whereIn('kind', ['changes', 'regenerate', 'rejected'])->whereNull('resolved_at')->get();

        return [
            $this->check('generate.start', 'Start frames approved', $this->shots->isEmpty() ? null : ! $noStart, true, $noStart, [], $this->shotLink($noStart[0] ?? null, 'shots.show', ['tab' => 'frames'])),
            $this->check('generate.end', 'End frames approved where the workflow uses one', $withEnd->isEmpty() ? null : ! $noEnd, true, $noEnd, [], $this->shotLink($noEnd[0] ?? null, 'shots.show', ['tab' => 'frames'])),
            $this->check('generate.video', 'Shot videos approved', $this->shots->isEmpty() ? null : ! $noVideo, true, $noVideo, [], $this->shotLink($noVideo[0] ?? null, 'generation.shot')),
            $this->check('generate.audio', 'Dialogue audio approved (speaking shots only)', $speaking->isEmpty() ? null : ! $noAudio, true, $noAudio, [], $this->shotLink($noAudio[0] ?? null, 'generation.shot', ['tab' => 'audio'])),
            $this->check('generate.lipsync', 'Lip-sync complete where used', $lipsync->isEmpty() ? null : ! $lipOpen, true, $lipOpen, [], $this->shotLink($lipOpen[0] ?? null, 'generation.shot')),
            $this->check('generate.review', 'No unresolved blocking review issues', $this->shots->isEmpty() ? null : $issues->isEmpty(), true,
                $issues->where('subject_type', Shot::class)->pluck('subject_id')->unique()->all(), [], $this->link('post.review')),
        ];
    }

    // ------------------------------------------------------------------ 05 Finish & Deliver

    private function checksDeliver(): array
    {
        $this->shots->load('videoAsset');
        $notInTimeline = $this->shots->reject(fn ($s) => self::approved($s->videoAsset))->pluck('id')->all();
        $failedFinishing = UpscaleItem::whereHas('job', fn ($q) => $q->where('project_id', $this->project->id))->whereIn('status', ['failed', 'processing', 'queued'])->count();
        $tracks = ShotAudioTrack::whereIn('shot_id', $this->shots->pluck('id'))->whereNotNull('asset_id')->with('asset')->get();
        $unsynced = $tracks->reject(fn ($t) => self::approved($t->asset))->pluck('shot_id')->unique()->all();
        $export = ResolveExport::where('project_id', $this->project->id)->where('status', 'ready')->exists();

        return [
            $this->check('deliver.timeline', 'Timeline content assembled from approved shot videos', $this->shots->isEmpty() ? null : ! $notInTimeline, true, $notInTimeline, [], $this->link('post.review')),
            $this->check('deliver.finishing', 'Finishing work complete', $failedFinishing === 0, true, [], [], $this->link('post.upscale')),
            $this->check('deliver.audio', 'Linked audio is approved and synchronised', $tracks->isEmpty() ? null : ! $unsynced, true, $unsynced, [], $this->shotLink($unsynced[0] ?? null, 'generation.shot', ['tab' => 'audio'])),
            $this->check('deliver.subtitles', 'Subtitles complete where required', null),   // no subtitle requirement is recorded on projects yet
            $this->check('deliver.preview', 'Final preview and delivery package ready', $this->shots->isEmpty() ? null : $export, true, [], [], $this->link('post.export')),
        ];
    }

    // ------------------------------------------------------------------ completion

    public static function canDeliver(User $user, Project $project): bool
    {
        if ($project->user_id === $user->id) {
            return true;   // the project owner directs the film
        }
        $m = ProjectMember::where('project_id', $project->id)->where('email', $user->email)->where('status', 'Accepted')->first();

        return $m && collect($m->grants)->contains(fn ($g) => in_array($g['role'] ?? '', ['Director', 'Assistant Director'], true));
    }

    /** "Complete stage & continue": validates permission and readiness, then records the completion. */
    public function complete(string $stage): array
    {
        $user = $this->user ?? throw new RuntimeException('Sign in first.');
        if ($user->cannot('update', $this->project)) {
            throw new RuntimeException('You are not allowed to complete stages on this project.');
        }
        if ($stage === 'deliver' && ! self::canDeliver($user, $this->project)) {
            throw new RuntimeException('Only the Director or Assistant Director can complete final delivery.');
        }
        $result = $this->stage($stage);
        if ($result['status'] === 'not_started') {
            throw new RuntimeException('This stage has no production records yet.');
        }
        if ($result['blocking_issues']) {
            return ['completed' => false, 'result' => $result];
        }
        WorkflowCompletion::updateOrCreate(['project_id' => $this->project->id, 'stage' => $stage],
            ['completed_by' => $user->id, 'snapshot' => ['percent' => $result['percent'], 'checks' => array_column($result['checks'], 'status', 'id')]]);
        Activity::log($this->project, 'workflow.completed', 'Stage '.self::STAGES[$stage][0].' '.self::STAGES[$stage][1].' completed');

        return ['completed' => true, 'result' => $this->stage($stage), 'next' => $this->nextStageLink($stage)];
    }

    public function nextStageLink(string $stage): ?string
    {
        $keys = array_keys(self::STAGES);
        $next = $keys[array_search($stage, $keys, true) + 1] ?? null;

        return $next ? $this->link(self::STAGES[$next][2]) : $this->link('projects.overview');
    }
}
