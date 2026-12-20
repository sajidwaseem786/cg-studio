<?php

namespace App\Livewire\Screenplay;

use App\Models\AnalysisContinuityNote;
use App\Models\Project;
use App\Models\ScreenplayAnalysis;
use App\Services\Screenplay\AnalysisApprovalService;
use App\Services\Screenplay\ScreenplayAnalysisService;
use App\Services\Screenplay\ScreenplayParser;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Screenplay Breakdown')]
class Workspace extends Component
{
    public Project $project;

    public ScreenplayAnalysis $analysis;

    #[Url]
    public string $tab = 'scenes';

    public string $notice = '';

    // Scene editor
    public ?int $editScene = null;

    public array $scene = [];

    // Character editor
    public ?int $editCharacter = null;

    public string $charName = '';

    public string $charDescription = '';

    public string $newCharacter = '';

    public array $mergeInto = [];

    // Locations / props
    public ?int $editLocation = null;

    public string $locationName = '';

    public ?int $editProp = null;

    public string $propName = '';

    public string $newProp = '';

    // Continuity notes
    public ?int $editNote = null;

    public array $note = ['scene' => '', 'category' => 'general', 'subject' => '', 'text' => ''];

    public function mount(Project $project, ScreenplayAnalysis $analysis): void
    {
        $this->authorize('view', $project);
        abort_unless($analysis->project_id === $project->id, 404);
        if (! in_array($this->tab, ['script', 'scenes', 'characters', 'locations', 'continuity', 'approve'], true)) {
            $this->tab = 'scenes';
        }
    }

    private function guardEdit(): void
    {
        $this->authorize('update', $this->project);
        abort_unless($this->analysis->isEditable(), 422, 'This analysis is locked. Reopen it to make corrections.');
    }

    private function names(string $csv, int $max = 100): array
    {
        return collect(explode(',', $csv))->map(fn ($n) => Str::limit(trim(preg_replace('/\s+/', ' ', $n)), $max, ''))
            ->filter()->unique()->values()->all();
    }

    private function changed(string $what): void
    {
        app(ScreenplayAnalysisService::class)->recount($this->analysis);
        $this->analysis->refresh();
        $this->notice = $what;
    }

    // ------------------------------------------------------------------ scenes

    public function startSceneEdit(int $id): void
    {
        $s = $this->analysis->scenes()->findOrFail($id);
        $this->editScene = $s->id;
        $this->scene = [
            'number' => $s->number, 'setting' => (string) $s->setting, 'location' => (string) $s->location, 'time' => (string) $s->time_of_day,
            'summary' => (string) $s->summary, 'characters' => implode(', ', $s->characters ?? []), 'props' => implode(', ', $s->props ?? []), 'notes' => (string) $s->notes,
        ];
        $this->resetValidation();
    }

    public function saveScene(): void
    {
        $this->guardEdit();
        $s = $this->analysis->scenes()->findOrFail($this->editScene);
        $this->validate([
            'scene.number' => ['required', 'string', 'max:10', 'regex:/^[0-9]+[A-Za-z]?$/'],
            'scene.setting' => ['nullable', Rule::in(['INT', 'EXT', 'INT/EXT'])],
            'scene.location' => ['required', 'string', 'max:150'],
            'scene.time' => ['nullable', 'string', 'max:40'],
            'scene.summary' => ['nullable', 'string', 'max:2000'],
            'scene.characters' => ['nullable', 'string', 'max:1000'],
            'scene.props' => ['nullable', 'string', 'max:1000'],
            'scene.notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['scene.number' => 'scene number', 'scene.location' => 'location']);

        $chars = array_map('mb_strtoupper', $this->names($this->scene['characters']));
        $props = array_map(fn ($p) => Str::title(mb_strtolower($p)), $this->names($this->scene['props']));
        foreach ($chars as $c) {
            $this->analysis->characters()->firstOrCreate(['name' => $c]);
        }
        foreach ($props as $p) {
            $this->analysis->props()->firstOrCreate(['name' => $p]);
        }
        $location = mb_strtoupper(trim($this->scene['location']));
        $time = mb_strtoupper(trim($this->scene['time']));
        $setting = $this->scene['setting'] ?: null;
        $s->update([
            'number' => strtoupper($this->scene['number']), 'setting' => $setting, 'location' => $location, 'time_of_day' => $time ?: null,
            'heading' => trim(($setting ? $setting.'. ' : '').$location.($time ? ' - '.$time : '')),
            'summary' => $this->scene['summary'] ?: null, 'characters' => $chars, 'props' => $props, 'notes' => $this->scene['notes'] ?: null,
        ]);
        $this->editScene = null;
        $this->changed("Scene {$s->code()} saved.");
    }

    public function deleteScene(int $id): void
    {
        $this->guardEdit();
        $s = $this->analysis->scenes()->findOrFail($id);
        $code = $s->code();
        $s->delete();
        $this->analysis->scenes()->get()->each(fn ($sc, $i) => $sc->update(['position' => $i + 1]));
        $this->changed("Scene {$code} removed from the breakdown (the screenplay file is unchanged).");
    }

    // ------------------------------------------------------------------ characters

    public function startCharacterEdit(int $id): void
    {
        $c = $this->analysis->characters()->findOrFail($id);
        $this->editCharacter = $c->id;
        $this->charName = $c->name;
        $this->charDescription = (string) $c->description;
        $this->resetValidation();
    }

    public function saveCharacter(): void
    {
        $this->guardEdit();
        $c = $this->analysis->characters()->findOrFail($this->editCharacter);
        $this->charName = mb_strtoupper(trim($this->charName));
        $this->validate([
            'charName' => ['required', 'string', 'max:100', Rule::unique('analysis_characters', 'name')->where('screenplay_analysis_id', $this->analysis->id)->ignore($c->id)],
            'charDescription' => ['nullable', 'string', 'max:500'],
        ], [], ['charName' => 'name']);
        if ($c->name !== $this->charName) {
            $this->renameInScenes('characters', $c->name, $this->charName);
            $this->analysis->continuityNotes()->where('subject', $c->name)->update(['subject' => $this->charName]);
        }
        $c->update(['name' => $this->charName, 'description' => $this->charDescription ?: null]);
        $this->editCharacter = null;
        $this->changed("Character {$this->charName} saved.");
    }

    public function toggleCharacter(int $id): void
    {
        $this->guardEdit();
        $c = $this->analysis->characters()->findOrFail($id);
        $c->update(['included' => ! $c->included]);
        $this->changed($c->included ? "{$c->name} included." : "{$c->name} excluded (no character folder will be created).");
    }

    public function mergeCharacter(int $id): void
    {
        $this->guardEdit();
        $from = $this->analysis->characters()->findOrFail($id);
        $to = $this->analysis->characters()->whereKeyNot($id)->findOrFail((int) ($this->mergeInto[$id] ?? 0));
        $this->renameInScenes('characters', $from->name, $to->name);
        $this->analysis->continuityNotes()->where('subject', $from->name)->update(['subject' => $to->name]);
        $to->update(['dialogue_lines' => $to->dialogue_lines + $from->dialogue_lines, 'description' => $to->description ?: $from->description]);
        $from->delete();
        unset($this->mergeInto[$id]);
        $this->changed("{$from->name} merged into {$to->name}.");
    }

    public function addCharacter(): void
    {
        $this->guardEdit();
        $this->newCharacter = mb_strtoupper(trim($this->newCharacter));
        $this->validate(['newCharacter' => ['required', 'string', 'max:100', Rule::unique('analysis_characters', 'name')->where('screenplay_analysis_id', $this->analysis->id)]],
            [], ['newCharacter' => 'character name']);
        $this->analysis->characters()->create(['name' => $this->newCharacter]);
        $this->reset('newCharacter');
        $this->changed('Character added. Assign them to scenes in the Scenes tab.');
    }

    // ------------------------------------------------------------------ locations & props

    public function startLocationEdit(int $id): void
    {
        $l = $this->analysis->locations()->findOrFail($id);
        $this->editLocation = $l->id;
        $this->locationName = $l->name;
    }

    public function saveLocation(): void
    {
        $this->guardEdit();
        $l = $this->analysis->locations()->findOrFail($this->editLocation);
        $this->locationName = mb_strtoupper(trim($this->locationName));
        $this->validate(['locationName' => ['required', 'string', 'max:150']], [], ['locationName' => 'location']);
        $this->analysis->scenes()->where('location', $l->name)->get()->each(function ($s) {
            $s->update(['location' => $this->locationName, 'heading' => trim(($s->setting ? $s->setting.'. ' : '').$this->locationName.($s->time_of_day ? ' - '.$s->time_of_day : ''))]);
        });
        $this->analysis->continuityNotes()->where('subject', $l->name)->update(['subject' => $this->locationName]);
        $l->delete(); // recount rebuilds (and merges) the location list from scenes
        $this->editLocation = null;
        $this->changed("Location renamed to {$this->locationName}.");
    }

    public function startPropEdit(int $id): void
    {
        $p = $this->analysis->props()->findOrFail($id);
        $this->editProp = $p->id;
        $this->propName = $p->name;
    }

    public function saveProp(): void
    {
        $this->guardEdit();
        $p = $this->analysis->props()->findOrFail($this->editProp);
        $this->propName = Str::title(mb_strtolower(trim($this->propName)));
        $this->validate(['propName' => ['required', 'string', 'max:100']], [], ['propName' => 'prop']);
        $existing = $this->analysis->props()->where('name', $this->propName)->whereKeyNot($p->id)->first();
        $this->renameInScenes('props', $p->name, $this->propName);
        $this->analysis->continuityNotes()->where('subject', $p->name)->update(['subject' => $this->propName]);
        $existing ? $p->delete() : $p->update(['name' => $this->propName]);
        $this->editProp = null;
        $this->changed("Prop saved as {$this->propName}.");
    }

    public function deleteProp(int $id): void
    {
        $this->guardEdit();
        $p = $this->analysis->props()->findOrFail($id);
        $this->renameInScenes('props', $p->name, null);
        $p->delete();
        $this->changed("{$p->name} removed from props.");
    }

    public function addProp(): void
    {
        $this->guardEdit();
        $this->newProp = Str::title(mb_strtolower(trim($this->newProp)));
        $this->validate(['newProp' => ['required', 'string', 'max:100', Rule::unique('analysis_props', 'name')->where('screenplay_analysis_id', $this->analysis->id)]],
            [], ['newProp' => 'prop']);
        $this->analysis->props()->create(['name' => $this->newProp]);
        $this->reset('newProp');
        $this->changed('Prop added. Assign it to scenes in the Scenes tab.');
    }

    /** Rename (or remove when $to is null) a name inside every scene's characters/props list. */
    private function renameInScenes(string $field, string $from, ?string $to): void
    {
        foreach ($this->analysis->scenes()->get() as $s) {
            $list = $s->{$field} ?? [];
            if (in_array($from, $list, true)) {
                $list = array_values(array_unique(array_filter(array_map(fn ($n) => $n === $from ? $to : $n, $list))));
                $s->update([$field => $list]);
            }
        }
    }

    // ------------------------------------------------------------------ continuity notes

    public function startNoteEdit(?int $id = null): void
    {
        $this->editNote = $id ?? 0;
        $n = $id ? $this->analysis->continuityNotes()->findOrFail($id) : null;
        $this->note = ['scene' => (string) ($n?->analysis_scene_id ?? ''), 'category' => $n->category ?? 'general', 'subject' => (string) ($n?->subject ?? ''), 'text' => (string) ($n?->note ?? '')];
        $this->resetValidation();
    }

    public function saveNote(): void
    {
        $this->guardEdit();
        $this->validate([
            'note.scene' => ['nullable', Rule::exists('analysis_scenes', 'id')->where('screenplay_analysis_id', $this->analysis->id)],
            'note.category' => ['required', Rule::in(array_keys(AnalysisContinuityNote::CATEGORIES))],
            'note.subject' => ['nullable', 'string', 'max:100'],
            'note.text' => ['required', 'string', 'max:500'],
        ], [], ['note.text' => 'note']);
        $data = ['analysis_scene_id' => $this->note['scene'] ?: null, 'category' => $this->note['category'], 'subject' => $this->note['subject'] ?: null, 'note' => $this->note['text']];
        $this->editNote ? $this->analysis->continuityNotes()->findOrFail($this->editNote)->update($data + ['source' => 'user'])
            : $this->analysis->continuityNotes()->create($data + ['source' => 'user']);
        $this->editNote = null;
        $this->notice = 'Continuity note saved.';
    }

    public function deleteNote(int $id): void
    {
        $this->guardEdit();
        $this->analysis->continuityNotes()->findOrFail($id)->delete();
        $this->notice = 'Continuity note deleted.';
    }

    // ------------------------------------------------------------------ approval

    public function approve(AnalysisApprovalService $service): void
    {
        $this->authorize('update', $this->project);
        try {
            $result = $service->approve($this->analysis, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('approve', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->analysis->refresh();
        $this->notice = "Breakdown approved. {$result['folders']} new folders created; report and CSV saved to 01 Screenplay / Script Analysis.";
    }

    public function reopen(AnalysisApprovalService $service): void
    {
        $this->authorize('update', $this->project);
        $service->reopen($this->analysis);
        $this->analysis->refresh();
        $this->notice = 'Reopened for corrections. Approve again when done.';
    }

    public function render()
    {
        $a = $this->analysis;
        $data = [
            'scenes' => $a->scenes()->get(),
            'characters' => $a->characters()->get(),
            'isEditable' => $a->isEditable(),
            'latestVersion' => $a->asset->currentVersion,
        ];

        if ($this->tab === 'script' && $a->script_text) {
            // Join wrapped lines (adjacent action or dialogue lines) back into paragraphs for reading.
            $merged = [];
            foreach ((new ScreenplayParser($a->settings ?? []))->parse($a->script_text)['elements'] as $el) {
                $last = $merged ? count($merged) - 1 : null;
                if ($last !== null && in_array($el['type'], ['action', 'dialogue'], true) && $merged[$last]['type'] === $el['type']
                    && $el['line'] === $merged[$last]['end'] + 1) {
                    $merged[$last]['text'] .= ' '.$el['text'];
                    $merged[$last]['end'] = $el['line'];

                    continue;
                }
                $merged[] = $el + ['end' => $el['line']];
            }
            $data['elements'] = $merged;
        }
        if ($this->tab === 'locations') {
            $data['locations'] = $a->locations()->get();
            $data['props'] = $a->props()->get();
        }
        if ($this->tab === 'continuity') {
            $data['notes'] = $a->continuityNotes()->with('scene')->get()->groupBy('category');
        }
        if ($this->tab === 'approve') {
            $data['plan'] = app(AnalysisApprovalService::class)->plannedFolders($a);
            $data['existingFolders'] = $this->project->folders()->pluck('name')->all();
            $a->load(['reportAsset', 'breakdownAsset', 'approver']);
        }

        return view('livewire.screenplay.workspace', $data);
    }
}
