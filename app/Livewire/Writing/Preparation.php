<?php

namespace App\Livewire\Writing;

use App\Models\PreparedImport;
use App\Models\PreparedItem;
use App\Models\Project;
use App\Services\Writing\PreparationRejected;
use App\Services\Writing\PreparationReview;
use App\Services\Writing\ProductionPreparer;
use App\Services\Writing\PromptCompiler;
use App\Services\Writing\PromptTemplates;
use App\Services\Writing\WritingAssistant;
use App\Support\Coins;
use App\Support\ProviderText;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/**
 * V1.43 AM-047 — review the prepared production drafts: department counts, exceptions first, Quick Fill All,
 * then Fine-tune / Swap / Suggest / Edit / Restore / Next / Approve & Next, bulk changes and safe rollback.
 * Next only navigates. Approve never releases a shot, completes a stage, generates or delivers.
 */
#[Layout('layouts.app')]
#[Title('Production preparation')]
class Preparation extends Component
{
    #[Locked]
    public int $projectId;

    #[Locked]
    public int $importId;

    public string $filter = 'all';

    public string $dept = '';

    public bool $includeSuggestions = false;

    public array $exclude = [];

    public array $reject = [];

    public array $selected = [];

    /** Owner decision 3: the director's preset choices in the preview (row key => preset id | 'none'). */
    public array $presetPicks = [];

    /** Version token of the record shown in the item panel (owner decision 2: stale versions are refused). */
    #[Locked]
    public ?string $approveVersion = null;

    public ?int $current = null;

    public string $panel = '';

    public array $edit = [];

    /** The values shown when the item was opened: only fields the director changes are saved. */
    #[Locked]
    public array $editOriginal = [];

    public array $bulk = ['scope' => 'scene', 'target' => '', 'field' => 'framing', 'value' => 'ms'];

    public ?array $bulkPreview = null;

    public ?int $transferTo = null;

    public ?array $suggestQuote = null;

    public string $notice = '';

    public array $problems = [];

    public function mount(PreparedImport $prepared, ?Project $project = null): void
    {
        $project = $project?->exists ? $project : Project::quickFor(auth()->user());
        abort_unless($prepared->project_id === $project->id, 404);
        abort_unless(auth()->user()->can('view', $project), 403);
        $this->projectId = $project->id;
        $this->importId = $prepared->id;
    }

    private function project(): Project
    {
        return Project::findOrFail($this->projectId);
    }

    private function imp(): PreparedImport
    {
        return PreparedImport::where('project_id', $this->projectId)->findOrFail($this->importId);
    }

    private function item(int $id): PreparedItem
    {
        return PreparedItem::where('prepared_import_id', $this->importId)->findOrFail($id);
    }

    private function fail(RuntimeException $e): void
    {
        $this->problems = $e instanceof PreparationRejected ? $e->errors : [ProviderText::neutral($e->getMessage())];
    }

    // ------------------------------------------------------------------ preview stage

    public function resolveCue(string $key, string $choice, ProductionPreparer $prep): void
    {
        $this->problems = [];
        try {
            $prep->resolveCue($this->imp(), auth()->user(), $key, $choice);
            $this->notice = 'Cue resolved ('.$choice.'). The preview was re-extracted.';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function toggleExclude(string $key): void
    {
        $this->exclude = in_array($key, $this->exclude, true) ? array_values(array_diff($this->exclude, [$key])) : [...$this->exclude, $key];
    }

    public function toggleReject(string $id): void
    {
        $this->reject = in_array($id, $this->reject, true) ? array_values(array_diff($this->reject, [$id])) : [...$this->reject, $id];
    }

    public function quickFill(int $revision, ProductionPreparer $prep): void
    {
        $this->problems = [];
        try {
            $r = $prep->apply($this->imp(), auth()->user(), ['include_suggestions' => $this->includeSuggestions, 'exclude' => $this->exclude, 'reject' => $this->reject,
                'presets' => $this->presetPicks], $revision);
            $t = collect($r)->except('screenplay');
            $this->notice = 'Quick Fill All done — '.$t->sum('created').' created, '.$t->sum('filled').' filled, '.$t->sum('updated').' updated, '.$t->sum('kept').' kept, '
                .$t->sum('skipped').' skipped. Everything is a draft; nothing was approved, generated or released. Screenplay: '.$r['screenplay'].'.';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    /** Swap or clear a preselected preset before Quick Fill (nothing is saved until Quick Fill All). */
    public function pickPreset(string $key, string $choice): void
    {
        $this->presetPicks[$key] = $choice === 'none' ? 'none' : (string) (int) $choice;
    }

    public function discard(ProductionPreparer $prep)
    {
        $prep->discard($this->imp(), auth()->user());

        return $this->redirect($this->project()->kind === 'quick' ? route('quick.index') : route('story.index', $this->projectId), navigate: true);
    }

    public function rollback(ProductionPreparer $prep): void
    {
        $this->problems = [];
        try {
            $r = $prep->rollback($this->imp(), auth()->user());
            $this->notice = "Rolled back: {$r['restored']} field(s) restored, {$r['deleted']} record(s) removed."
                .($r['kept'] ? ' Kept later edits: '.implode('; ', array_slice($r['kept'], 0, 8)).'.' : '')
                .($r['kept_records'] ? ' Kept records: '.implode('; ', array_slice($r['kept_records'], 0, 8)).'.' : '');
            $this->current = null;
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    // ------------------------------------------------------------------ approve

    public function approveSelected(PreparationReview $rev): void
    {
        $r = $rev->approveMany(PreparedItem::where('prepared_import_id', $this->importId)->whereIn('id', $this->selected)->get(), auth()->user());
        $this->report($r);
        $this->selected = [];
    }

    public function approveAllEligible(PreparationReview $rev): void
    {
        $this->report($rev->approveAllEligible($this->imp(), auth()->user()));
    }

    private function report(array $r): void
    {
        $this->notice = count($r['approved']).' approved'.($r['skipped'] ? ', '.count($r['skipped']).' not approved' : '').'.';
        $this->problems = array_slice($r['skipped'], 0, 20);
    }

    // ------------------------------------------------------------------ item review

    public function open(int $id): void
    {
        $i = $this->item($id);
        $this->current = $i->id;
        $this->panel = '';
        $this->problems = [];
        $m = $i->entity();
        $this->approveVersion = app(PreparationReview::class)->approvalVersion($i);
        $this->edit = collect(PreparationReview::editable($i->department))->mapWithKeys(fn ($o, $f) => [$f => $m ? ProductionPreparer::get($m, $f)
            : ($i->fields[$f]['edited'] ?? $i->fields[$f]['value'] ?? null)])->map(fn ($v) => is_array($v) ? json_encode($v) : $v)->all();
        $this->editOriginal = $this->edit;
    }

    public function saveEdit(PreparationReview $rev): bool
    {
        $this->problems = [];
        if (! $this->current) {
            return false;
        }
        $i = $this->item($this->current);
        // Only what the director changed in this window is saved; values changed elsewhere are never overwritten.
        $changed = collect($this->edit)->filter(fn ($v, $f) => ! ProductionPreparer::same($this->editOriginal[$f] ?? null, $v))->all();
        if (! $changed) {
            return true;
        }
        try {
            if ($this->approveVersion !== null && $this->approveVersion !== $rev->approvalVersion($i)) {
                throw new RuntimeException('This record changed in another window. Reopen it to see the current version — your edit was not saved.');
            }
            $rev->update($i, auth()->user(), $changed, $i->revision);
            $this->approveVersion = $rev->approvalVersion($i->fresh());   // the version just saved is the one reviewed
            $this->editOriginal = $this->edit;
            $this->notice = 'Saved. The item is a draft again until you approve it.';

            return true;
        } catch (RuntimeException $e) {
            $this->fail($e);

            return false;
        }
    }

    /** Swap: one click picks a compatible alternative (no typing) and saves it. */
    public function swap(string $field, string $value, PreparationReview $rev): void
    {
        $this->edit[$field] = $value;
        $this->saveEdit($rev);
    }

    public function resolveConflict(PreparationReview $rev): void
    {
        $i = $this->item($this->current);
        try {
            $rev->resolve($i, auth()->user(), $i->revision);
            $this->notice = 'Conflict marked as resolved by you.';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function restore(PreparationReview $rev): void
    {
        $i = $this->item($this->current);
        try {
            $rev->restore($i, auth()->user(), $i->revision);
            $this->open($i->id);
            $this->notice = 'Prepared values restored.';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    private function queue(): array
    {
        return $this->filtered($this->imp()->items()->orderBy('id')->get())->pluck('id')->all();
    }

    /** Next: navigation only — nothing is saved or approved. */
    public function next(): void
    {
        $q = $this->queue();
        $pos = array_search($this->current, $q, true);
        $nextId = $q[$pos === false ? 0 : $pos + 1] ?? null;
        $nextId ? $this->open($nextId) : $this->current = null;
    }

    /** Approve & Next: validates and saves the current item, approves it, then moves on. Focus stays on failure. */
    public function approveNext(PreparationReview $rev): void
    {
        if (! $this->current || ! $this->saveEdit($rev)) {
            return;
        }
        try {
            $i = $this->item($this->current)->fresh();
            $rev->approve($i, auth()->user(), $i->revision, $this->approveVersion);
            $this->notice = 'Approved: '.$i->label.'.';
            $this->next();
        } catch (RuntimeException $e) {
            $this->fail($e);
            $this->dispatch('cg143-focus-item');
        }
    }

    // ------------------------------------------------------------------ suggest (billable → quote first)

    private function suggestPrompt(): array
    {
        $i = $this->item($this->current);
        $src = 'Improve only this prepared item and return it in the output contract: '.json_encode(['department' => $i->department, 'label' => $i->label,
            'fields' => collect($i->fields)->except('_key')->map(fn ($f) => $f['edited'] ?? $f['value'] ?? null)->all()], JSON_UNESCAPED_UNICODE);
        $tpl = app(PromptTemplates::class)->published('analyse');
        $c = app(PromptCompiler::class)->compile($this->project(), auth()->user(), 'analyse', $tpl, '');
        $input = "<<<SOURCE\n{$src}\nSOURCE>>>";

        return [$c['text'], $input, $c['pins'], WritingAssistant::inputs('suggest', $c['text']."\n".$input, $c['pins'], $i->revision)];
    }

    public function suggest(WritingAssistant $wa): void
    {
        $this->problems = [];
        [$ins, $input, , $inputs] = $this->suggestPrompt();
        try {
            $q = $wa->quote(auth()->user(), $this->project(), 'suggest', $ins."\n".$input, $inputs);
            $this->suggestQuote = ['id' => $q->id, 'label' => Coins::labelCoins($q->coins), 'key' => (string) Str::uuid()];
            $this->panel = 'suggest';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function confirmSuggest(WritingAssistant $wa)
    {
        if (! $this->suggestQuote) {
            return null;
        }
        [$ins, $input, $pins, $inputs] = $this->suggestPrompt();
        try {
            $op = $wa->send(auth()->user(), $this->project(), $this->suggestQuote['id'], 'suggest', $ins, $input, $inputs, $this->suggestQuote['key'], null, $pins);
        } catch (RuntimeException $e) {
            $this->fail($e);

            return null;
        } finally {
            $this->suggestQuote = null;
        }
        if ($op->prepared_import_id) {
            return $this->redirect($this->project()->kind === 'quick' ? route('quick.preparation', $op->prepared_import_id) : route('preparation.show', [$this->projectId, $op->prepared_import_id]), navigate: true);
        }
        $this->problems = [$op->error ?: 'No usable suggestion was returned.'];

        return null;
    }

    // ------------------------------------------------------------------ bulk

    public function previewBulk(PreparationReview $rev): void
    {
        $this->problems = [];
        $target = $this->bulk['scope'] === 'selection'
            ? PreparedItem::where('prepared_import_id', $this->importId)->whereIn('id', $this->selected)->where('entity_type', \App\Models\Shot::class)->pluck('entity_id')->all()
            : $this->bulk['target'];
        try {
            $this->bulkPreview = $rev->bulkPreview($this->project(), auth()->user(), $this->bulk['scope'], $target, $this->bulk['field'], $this->bulk['value']) + ['target' => $target];
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    public function commitBulk(PreparationReview $rev): void
    {
        if (! $this->bulkPreview) {
            return;
        }
        try {
            $r = $rev->bulkCommit($this->project(), auth()->user(), $this->bulk['scope'], $this->bulkPreview['target'], $this->bulk['field'], $this->bulk['value'], $this->bulkPreview['expected']);
            $this->notice = 'Changed '.count($r['changed']).' shot(s): '.implode(', ', $r['changed']).'.'.($r['excluded'] ? ' Skipped (locked): '.implode(', ', $r['excluded']).'.' : '')
                .($r['conflicts'] ? ' Not changed (conflict): '.implode(', ', $r['conflicts']).'.' : '');
            $this->bulkPreview = null;
        } catch (RuntimeException $e) {
            $this->fail($e);
            $this->bulkPreview = null;
        }
    }

    // ------------------------------------------------------------------ Quick Creation transfer

    public function transfer(ProductionPreparer $prep): void
    {
        $this->problems = [];
        $target = Project::where('kind', '!=', 'quick')->findOrFail((int) $this->transferTo);
        try {
            $done = $prep->transfer($this->imp(), auth()->user(), $target, $this->selected);
            $this->notice = count($done).' item(s) transferred to '.$target->title.'.';
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
    }

    // ------------------------------------------------------------------ render

    /** Where the saved record lives in its production module (owner decision 1: same record, stable id). */
    private function recordLink(PreparedItem $i): ?array
    {
        $m = $i->entity();
        if (! $m || $this->project()->kind === 'quick') {
            return null;
        }
        $p = $this->projectId;

        return match (true) {
            $m instanceof \App\Models\AnalysisScene => ['Screenplay scene record #'.$m->id.' (revision '.($m->analysis?->asset_version_id ?? '?').')', $m->screenplay_analysis_id ? route('screenplay.analysis', [$p, $m->screenplay_analysis_id]) : route('screenplay.index', $p)],
            $m instanceof \App\Models\ProductionCue && $m->department === 'blocking' => ['Blocking record #'.$m->id, route('world.index', $p).($m->shot_id ? '?shot='.$m->shot_id : '')],
            $m instanceof \App\Models\ProductionCue => [\App\Models\ProductionCue::DEPARTMENTS[$m->department].' cue #'.$m->id, $m->shot_id ? route('shots.show', [$p, $m->shot_id, 'tab' => 'audio']) : null],
            $m instanceof \App\Models\Character => ['Character #'.$m->id, route('characters.show', [$p, $m->id])],
            $m instanceof \App\Models\CharacterLook => ['Look #'.$m->id, route('characters.show', [$p, $m->character_id, 'tab' => 'looks'])],
            $m instanceof \App\Models\Shot => ['Shot '.$m->code(), route('shots.show', [$p, $m->id])],
            default => null,
        };
    }

    private function filtered($items)
    {
        return $items->filter(fn ($i) => ($this->dept === '' || $i->department === $this->dept) && match ($this->filter) {
            'missing' => collect($i->issues ?? [])->contains(fn ($x) => $x['type'] === 'missing'),
            'conflicts' => collect($i->issues ?? [])->contains(fn ($x) => $x['type'] === 'conflict') || $i->status === 'conflict',
            default => true,
        })->values();
    }

    public function render(ProductionPreparer $prep, PreparationReview $rev)
    {
        $imp = $this->imp();
        $project = $this->project();
        $plan = $imp->status === 'preview' ? collect($prep->plan($imp, ['include_suggestions' => $this->includeSuggestions]))->filter(fn ($p) => ($this->dept === '' || $p['department'] === $this->dept) && match ($this->filter) {
            'missing' => collect($p['issues'])->contains(fn ($x) => $x['type'] === 'missing'),
            'conflicts' => collect($p['issues'])->contains(fn ($x) => $x['type'] === 'conflict'),
            default => true,
        })->values() : collect();
        $items = $imp->status !== 'preview' ? $this->filtered($imp->items()->orderBy('id')->get()) : collect();
        $cur = $this->current ? PreparedItem::where('prepared_import_id', $imp->id)->find($this->current) : null;

        return view('livewire.writing.preparation', [
            'imp' => $imp, 'project' => $project, 'plan' => $plan, 'items' => $items, 'counts' => $rev->counts($imp, $prep),
            'diff' => $imp->status === 'preview' ? $prep->diff($imp) : [], 'cur' => $cur,
            'presetRows' => $imp->status === 'preview' ? $prep->presetPlan($imp, ['include_suggestions' => $this->includeSuggestions, 'presets' => $this->presetPicks]) : [],
            'approval' => $cur ? $rev->approvalContext($cur) : null, 'record' => $cur ? $this->recordLink($cur) : null,
            'why' => $cur ? $rev->ineligible($cur) : null, 'canEdit' => auth()->user()->can('update', $project),
            'eligibleCount' => $items->filter(fn ($i) => $rev->ineligible($i) === null)->count(),
            'targets' => $project->kind === 'quick' ? Project::where('user_id', auth()->id())->where('kind', '!=', 'quick')->orderBy('title')->get(['id', 'title']) : collect(),
            'docCounts' => collect(\App\Services\Writing\ImportContract::groups())->keys()->mapWithKeys(fn ($g) => [$g => count($imp->document[$g] ?? [])])->all(),
        ]);
    }
}
