<?php

namespace App\Livewire\Presets;

use App\Models\AiModelPreset;
use App\Models\LibraryPreset;
use App\Support\AiCatalogue;
use App\Support\CameraPresetMap;
use App\Support\Workspaces;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * V1.40 responsive UX amendment: the "Apply an existing preset" drawer (prototype "v32-manager-<route>" inside
 * aside.cgux-drawer). It is the same Universal Preset Manager — the central LibraryPreset library and the
 * AI Generation Presets — shown next to a workspace; there is no second preset system.
 *
 * Applying is free and only fills the workspace's own inputs in the browser (like the per-field preset
 * loaders do); nothing is saved, generated or charged until the user does that on the page.
 * In Quick Creation it never reads or writes project / shot data.
 */
class Drawer extends Component
{
    public const LIBRARIES = ['All', 'CG Studio', 'Personal', 'Project', 'Public'];

    public const MODES = ['Merge', 'Replace', 'Selective'];

    public string $workspace = '';

    public string $context = '';

    public string $category = 'All';

    public string $library = 'All';

    public ?int $presetId = null;

    public string $mode = 'Merge';

    /** Inputs found on the page by resources/js/cgux.js: [{key, fields[], label, kind}] */
    public array $targets = [];

    /** Target keys ticked in Selective mode. */
    public array $chosen = [];

    public bool $gear = false;

    public string $status = '';

    public function mount(string $workspace): void
    {
        abort_unless(Workspaces::get($workspace), 404);
        $this->workspace = $workspace;
        $this->context = $this->contextLine();
    }

    private function ws(): array
    {
        $ws = Workspaces::get($this->workspace);
        if (! \App\Services\Voice\VoiceStudio::enabled()) { // I12 off: no character voice presets anywhere
            $ws['categories'] = array_values(array_diff($ws['categories'], ['character_voice']));
        }

        return $ws;
    }

    public function quick(): bool
    {
        return $this->ws()['area'] === 'quick';
    }

    /** "Standalone · Image Creation · No project or shot required" or "Project · Scene / Shot". */
    private function contextLine(): string
    {
        if ($this->quick()) {
            return 'Standalone · '.$this->ws()['label'].' · No project or shot required';
        }
        $route = request()->route();
        $project = $route?->parameter('project');
        $shot = $route?->parameter('shot');
        $project = is_object($project) ? $project : ($project ? \App\Models\Project::find($project) : null);
        $shot = is_object($shot) ? $shot : ($shot ? \App\Models\Shot::find($shot) : null);
        $shot = $shot && (! $project || $shot->project_id === $project->id) ? $shot : null;

        return ($project?->title ?? 'Project').' · '.($shot?->scene_number ? 'Scene '.$shot->scene_number : 'No scene').' / '.($shot ? 'Shot '.$shot->code() : 'No shot').' · '.$this->ws()['label'];
    }

    /** Called by cgux.js whenever the drawer opens or the page changes. */
    #[On('cgux-targets')]
    public function setTargets(array $targets): void
    {
        $this->targets = array_values(array_map(fn ($t) => [
            'key' => (string) ($t['key'] ?? ''),
            'fields' => array_values(array_filter((array) ($t['fields'] ?? []), 'is_string')),
            'label' => mb_substr((string) ($t['label'] ?? 'Input'), 0, 80),
            'kind' => ($t['kind'] ?? '') === 'loader' ? 'loader' : 'text',
        ], array_slice(array_filter($targets, 'is_array'), 0, 60)));
        $this->chosen = array_values(array_intersect($this->chosen, array_column($this->targets, 'key'))) ?: array_column($this->mapping(), 'key');
    }

    public function updatedPresetId(): void
    {
        $this->status = '';
        $this->chosen = array_column($this->mapping(), 'key');
    }

    public function updatedCategory(): void
    {
        $this->presetId = null;
        $this->status = '';
    }

    public function updatedLibrary(): void
    {
        $this->updatedCategory();
    }

    public function choose(int $id): void
    {
        $this->presetId = $id;
        $this->updatedPresetId();
    }

    private function presets()
    {
        $uid = auth()->id();
        $cats = $this->ws()['categories'];

        return LibraryPreset::visibleTo($uid)
            ->whereIn('category', $this->category !== 'All' && in_array($this->category, $cats, true) ? [$this->category] : $cats)
            ->when($this->library === 'CG Studio', fn ($q) => $q->whereNull('user_id'))
            ->when($this->library === 'Personal', fn ($q) => $q->where('user_id', $uid))
            ->when($this->library === 'Public', fn ($q) => $q->whereNotNull('user_id')->where('user_id', '!=', $uid)->where('is_public', true)->where('moderation_status', 'public'))
            // Presets are not stored per project (decision 26, to confirm): the Project library is empty.
            ->when($this->library === 'Project', fn ($q) => $q->whereRaw('1 = 0'))
            ->orderByRaw('user_id is not null')->orderBy('category')->orderBy('position')->orderBy('id')
            ->get();
    }

    private function preset(): ?LibraryPreset
    {
        return $this->presetId ? $this->presets()->firstWhere('id', $this->presetId) : null;
    }

    /**
     * Automatic input mapping: the page's preset loaders for this preset's field; when there are none, the
     * first free-text input (creative instructions / prompt / notes) receives the preset text.
     */
    private function mapping(): array
    {
        $p = $this->preset();
        if (! $p) {
            return [];
        }
        $loaders = array_values(array_filter($this->targets, fn ($t) => $t['kind'] === 'loader' && in_array($p->field, $t['fields'], true)));
        if ($loaders) {
            return $loaders;
        }
        $text = array_values(array_filter($this->targets, fn ($t) => $t['kind'] === 'text'));

        return $text ? [$text[0]] : [];
    }

    public function apply(): void
    {
        $p = $this->preset();
        if (! $p) {
            $this->status = 'Choose a preset first.';

            return;
        }
        $keys = $this->mode === 'Selective'
            ? array_values(array_intersect(array_column($this->targets, 'key'), $this->chosen))
            : array_column($this->mapping(), 'key');
        if (! $keys) {
            $this->status = $this->mode === 'Selective' ? 'Tick at least one input.' : 'This screen has no input that accepts “'.$p->field_label.'” presets.';

            return;
        }
        $mapped = str_starts_with($p->field, 'camera|') ? CameraPresetMap::changes($p)['details'] : [];
        unset($mapped['director_notes']);
        // Free: no coins, no provider call, nothing saved. The browser fills the inputs (cgux.js).
        $this->dispatch('cgux-apply', value: $p->value, name: $p->name, keys: $mapped, targets: $keys, mode: strtolower($this->mode));
        $labels = array_column(array_filter($this->targets, fn ($t) => in_array($t['key'], $keys, true)), 'label');
        $this->status = '“'.$p->name.'” applied to '.implode(', ', $labels).' — free. Save or generate on the page when ready.';
    }

    /** AI model selection: the same per-task choice as AI Generation Presets (free; quotes stay on the page). */
    public function pickModel(string $model): void
    {
        $task = $this->ws()['task'];
        if (! $task || ! isset(AiCatalogue::models($task)[$model])) {
            return;
        }
        AiModelPreset::updateOrCreate(['user_id' => auth()->id(), 'task' => $task], ['model' => $model]);
        $this->status = 'AI model for '.(AiCatalogue::task($task)[1] ?? $task).' set to '.(AiCatalogue::models($task)[$model]['name'] ?? $model).'. Paid generation still needs a confirmed quote.';
    }

    public function render()
    {
        $ws = $this->ws();
        $presets = $this->presets();
        $p = $this->presetId ? $presets->firstWhere('id', $this->presetId) : null;
        $task = $ws['task'];
        $models = $task ? AiCatalogue::models($task) : [];
        $model = $models ? AiModelPreset::pick($task, $models, AiCatalogue::recommended($task)) : null;
        $categories = array_values(array_filter(array_keys(LibraryPreset::CATEGORIES), fn ($c) => in_array($c, $ws['categories'], true)));

        return view('livewire.presets.drawer', [
            'ws' => $ws,
            'quick' => $this->quick(),
            'presets' => $presets,
            'p' => $p,
            'mapping' => $this->mapping(),
            'categories' => $categories,
            'libraries' => $this->quick() ? ['All', 'CG Studio', 'Personal', 'Public'] : self::LIBRARIES,
            'models' => $models,
            'model' => $model,
        ]);
    }
}
