<?php

namespace App\Livewire\Presets;

use App\Models\LibraryPreset;
use App\Models\PresetAssignment;
use App\Models\Project;
use App\Models\Shot;
use App\Services\Presets\PresetResolver;
use App\Services\Presets\PresetStack;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * V1.41.2 AM-024 / AM-029 / §07: several presets on one shot as removable tags, property-level conflict review
 * (keep existing · use incoming · select individual settings · cancel), compiled instruction preview with the source
 * of every value, Smart Sliders (manual, free — they never start generation) and reset to inherited settings.
 */
class Stack extends Component
{
    #[Locked]
    public Project $project;

    #[Locked]
    public Shot $shot;

    public string $level = 'shot';

    public string $search = '';

    public ?array $conflict = null;     // ['preset' => id, 'items' => [...], 'choices' => [prop => current|incoming]]

    public array $sliders = [];

    public string $notice = '';

    public string $error = '';

    public function mount(Project $project, Shot $shot): void
    {
        abort_unless(auth()->user()->can('view', $project) && $shot->project_id === $project->id, 404);
        $manual = PresetAssignment::where('project_id', $project->id)->where('level', 'manual')->where('scope_key', (string) $shot->id)->get()->flatMap->values;
        foreach (config('v1412.smart_sliders') as $k => $s) {
            $idx = array_search(rtrim((string) ($manual[$s['property']] ?? ''), $s['unit']), array_map('strval', $s['values']), true);
            $this->sliders[$k] = $idx === false ? $s['default'] : $idx + 1;
        }
    }

    private function scope(): ?string
    {
        return match ($this->level) {
            'shot', 'manual' => (string) $this->shot->id,
            'scene' => (string) $this->shot->scene_number,
            'sequence' => $this->shot->storyboard_id ? (string) $this->shot->storyboard_id : null,
            default => null,
        };
    }

    private function run(callable $fn): void
    {
        $this->notice = $this->error = '';
        try {
            $fn(app(PresetStack::class));
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function add(int $presetId, ?string $resolution = null): void
    {
        $preset = LibraryPreset::visibleTo(auth()->id())->findOrFail($presetId);
        $this->run(function (PresetStack $stack) use ($preset, $resolution) {
            $choices = $this->conflict['choices'] ?? [];
            $r = $stack->add(auth()->user(), $this->project, $this->level, $this->scope(), $preset, $resolution, $choices);
            if (! $r['saved']) {
                $this->conflict = ['preset' => $preset->id, 'name' => $preset->name, 'items' => $r['conflicts'],
                    'choices' => collect($r['conflicts'])->mapWithKeys(fn ($c) => [$c['property'] => 'current'])->all()];

                return;
            }
            $this->conflict = null;
            $this->notice = "“{$preset->name}” applied at {$this->level} level".($resolution ? ' after your conflict choice.' : '.');
        });
    }

    public function resolve(string $how): void
    {
        if (! $this->conflict) {
            return;
        }
        if ($how === 'cancel') {
            $this->conflict = null;
            $this->notice = 'Nothing was changed.';

            return;
        }
        $this->add($this->conflict['preset'], $how);
    }

    public function remove(int $id): void
    {
        $this->run(fn (PresetStack $s) => $s->remove(auth()->user(), PresetAssignment::where('project_id', $this->project->id)->findOrFail($id)));
    }

    public function resetLevel(): void
    {
        $this->run(fn (PresetStack $s) => $s->reset(auth()->user(), $this->project, $this->level, $this->scope()));
        $this->notice = 'Reset to inherited settings.';
    }

    /** Smart Slider moved: a manual override for this shot. Free — nothing is generated or charged. */
    public function updatedSliders($value, $key): void
    {
        $s = config('v1412.smart_sliders')[$key] ?? null;
        if (! $s) {
            return;
        }
        $step = max(1, min(count($s['values']), (int) $value));
        $this->run(function (PresetStack $stack) use ($s, $step) {
            $existing = PresetAssignment::where('project_id', $this->project->id)->where('level', 'manual')->where('scope_key', (string) $this->shot->id)->get();
            foreach ($existing as $a) {   // one manual value per property
                $vals = $a->values;
                unset($vals[$s['property']]);
                $vals ? $a->update(['values' => $vals]) : $a->delete();
            }
            $stack->add(auth()->user(), $this->project, 'manual', (string) $this->shot->id, [$s['property'] => $s['values'][$step - 1].$s['unit']]);
            $this->notice = "{$s['label']}: {$s['steps'][$step - 1]} (manual override for this shot).";
        });
    }

    public function render()
    {
        $stack = app(PresetStack::class);
        $eff = $stack->effective($this->project, $this->shot, auth()->user(), [], []);
        $assigned = PresetAssignment::with('preset')->where('project_id', $this->project->id)->where('level', $this->level)->where('scope_key', $this->scope())->get();
        $results = $this->search === '' ? collect() : LibraryPreset::visibleTo(auth()->id())
            ->where(fn ($q) => $q->where('name', 'like', "%{$this->search}%")->orWhere('field_label', 'like', "%{$this->search}%")->orWhere('value', 'like', "%{$this->search}%"))
            ->orderBy('category')->limit(12)->get();
        $assignedIds = $assigned->pluck('library_preset_id')->filter()->all();

        return view('livewire.presets.stack', ['eff' => $eff, 'assigned' => $assigned, 'results' => $results, 'assignedIds' => $assignedIds,
            'compiled' => PresetResolver::compile($eff['values'])]);
    }
}
