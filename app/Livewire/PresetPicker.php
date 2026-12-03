<?php

namespace App\Livewire;

use App\Models\Preset;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Modelable;
use Livewire\Component;

class PresetPicker extends Component
{
    #[Modelable]
    public $value = null;

    #[Locked]
    public string $category = '';

    public string $label = '';
    public bool $adding = false;
    public string $customName = '';

    public function addCustom(): void
    {
        $this->validate(['customName' => ['required', 'string', 'max:100']]);

        abort_unless(in_array($this->category, Preset::CATEGORIES, true), 422);

        $preset = Preset::firstOrCreate([
            'user_id' => auth()->id(),
            'category' => $this->category,
            'name' => trim($this->customName),
        ]);

        $this->value = $preset->id;
        $this->reset('customName', 'adding');
    }

    public function render()
    {
        $presets = Preset::query()
            ->where('category', $this->category)
            ->where(fn($q) => $q->whereNull('user_id')->orWhere('user_id', auth()->id()))
            ->orderBy('name')
            ->get();

        return view('livewire.preset-picker', compact('presets'));
    }
}