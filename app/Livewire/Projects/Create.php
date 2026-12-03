<?php

namespace App\Livewire\Projects;

use App\Models\Project;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('New Project')]
class Create extends Component
{
    // Production details + Technical settings
    public string $title = '';
    public string $type = 'short_film';
    public $duration_minutes = 8;
    public string $primary_language = 'en';
    public string $aspect_ratio = '16:9';
    public $frame_rate = 24;
    public $genre_preset_id = null;

    // Additional project setup
    public $target_audience_preset_id = null;
    public $brief_preset_id = null;
    public $visual_approach_preset_id = null;
    public $target_budget_coins = 1000;
    public ?string $target_delivery_date = null;
    public string $visibility = 'private';

    #[Locked]
    public ?int $projectId = null;

    public string $notice = '';

    private function presetRule(string $category): array
    {
        return [
            'nullable',
            Rule::exists('presets', 'id')->where(function ($q) use ($category) {
                $q->where('category', $category)->where(function ($q) {
                    $q->whereNull('user_id')->orWhere('user_id', auth()->id());
                });
            }),
        ];
    }

    private function coreRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Project::TYPES))],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'primary_language' => ['required', Rule::in(array_keys(Project::LANGUAGES))],
            'aspect_ratio' => ['required', Rule::in(Project::ASPECT_RATIOS)],
            'frame_rate' => ['required', 'integer', Rule::in(Project::FRAME_RATES)],
            'genre_preset_id' => $this->presetRule('genre'),
        ];
    }

    private function settingsRules(): array
    {
        return [
            'target_audience_preset_id' => $this->presetRule('target_audience'),
            'brief_preset_id' => $this->presetRule('project_brief'),
            'visual_approach_preset_id' => $this->presetRule('visual_approach'),
            'target_budget_coins' => ['required', 'integer', 'min:0', 'max:10000000'],
            'target_delivery_date' => ['nullable', 'date'],
            'visibility' => ['required', Rule::in(array_keys(Project::VISIBILITIES))],
        ];
    }

    private function emptyToNull(array $data): array
    {
        foreach (['genre_preset_id', 'target_audience_preset_id', 'brief_preset_id', 'visual_approach_preset_id', 'target_delivery_date'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] ?: null;
            }
        }

        return $data;
    }

    public function createProject(): void
    {
        abort_if($this->projectId, 422);
        $this->notice = '';

        $data = $this->emptyToNull($this->validate($this->coreRules()));

        $project = auth()->user()->projects()->create($data);

        $this->projectId = $project->id;
        $this->notice = 'Project created. You can now save the additional setup.';
    }

    public function saveSettings(): void
    {
        abort_unless($this->projectId, 422);
        $this->notice = '';

        $data = $this->emptyToNull($this->validate($this->settingsRules()));

        Project::where('user_id', auth()->id())->findOrFail($this->projectId)->update($data);

        $this->notice = 'Project settings saved.';
    }

    public function exportJson()
    {
        $payload = $this->only([
            'title',
            'type',
            'duration_minutes',
            'primary_language',
            'aspect_ratio',
            'frame_rate',
            'genre_preset_id',
            'target_audience_preset_id',
            'brief_preset_id',
            'visual_approach_preset_id',
            'target_budget_coins',
            'target_delivery_date',
            'visibility',
        ]);

        return response()->streamDownload(
            function () use ($payload) {
                echo json_encode($payload, JSON_PRETTY_PRINT);
            },
            Str::slug($this->title ?: 'project') . '-settings.json',
            ['Content-Type' => 'application/json']
        );
    }

    public function resetForm(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.projects.create');
    }
}