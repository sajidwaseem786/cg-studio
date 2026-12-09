<?php

namespace App\Livewire\Presets;

use App\Models\LibraryPreset;
use App\Support\CameraPresetMap;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The visual preset picker of the V1.23 prototype ("SELECT · NO PROMPT REQUIRED").
 * Opened from an <x-preset-field> next to a creative field; the chosen preset is sent back to
 * that field in the browser (it fills the field like typing would; nothing is saved until the form is).
 */
class Picker extends Component
{
    public bool $open = false;

    public array $fields = [];

    public string $target = '';

    public string $title = '';

    public string $search = '';

    #[On('open-preset-picker')]
    public function openPicker(array $fields, string $target, string $title = ''): void
    {
        $this->fields = array_values(array_filter($fields, 'is_string'));
        $this->target = $target;
        $this->title = $title ?: (LibraryPreset::whereIn('field', $this->fields)->value('field_label') ?? 'Presets');
        $this->search = '';
        $this->open = (bool) $this->fields;
    }

    public function pick(int $id): void
    {
        $p = LibraryPreset::visibleTo(auth()->id())->whereIn('field', $this->fields)->find($id);
        if (! $p) {
            return;
        }
        $keys = str_starts_with($p->field, 'camera|') ? CameraPresetMap::changes($p)['details'] : [];
        unset($keys['director_notes']);
        $this->dispatch('preset-picked', target: $this->target, value: $p->value, name: $p->name, keys: $keys);
        $this->open = false;
    }

    public function clear(): void
    {
        $this->dispatch('preset-picked', target: $this->target, value: '', name: '', keys: [], clear: true);
        $this->open = false;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function render()
    {
        $presets = $this->open
            ? LibraryPreset::visibleTo(auth()->id())->whereIn('field', $this->fields)
                ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->search.'%')->orWhere('tags', 'like', '%'.$this->search.'%')->orWhere('value', 'like', '%'.$this->search.'%')))
                ->orderByRaw('user_id is not null')->orderBy('id')->get()
            : collect();
        $first = $presets->first() ?? LibraryPreset::whereIn('field', $this->fields)->first();

        return view('livewire.presets.picker', [
            'presets' => $presets,
            'createUrl' => $first ? route('presets.index', ['category' => $first->category, 'control' => $first->field, 'create' => 1]) : route('presets.index'),
        ]);
    }
}
