<?php

namespace App\Livewire\Projects;

use App\Models\Activity;
use App\Models\Project;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Project settings')]
class Edit extends Component
{
    public Project $project;

    public string $title = '';

    public string $type = '';

    public $duration_minutes;

    public string $primary_language = '';

    public string $aspect_ratio = '';

    public $frame_rate;

    public $genre_preset_id = null;

    public $target_audience_preset_id = null;

    public $brief_preset_id = null;

    public $visual_approach_preset_id = null;

    public $target_budget_coins;

    public ?string $target_delivery_date = null;

    public string $visibility = '';

    /** Chosen cover (an approved image of this project); empty = automatic. */
    public $cover_asset_id = null;

    public string $status = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('update', $project);
        $project->refresh();
        $this->fill($project->only(array_keys($this->rules())));
        $this->target_delivery_date = $project->target_delivery_date?->format('Y-m-d');
    }

    private function presetRule(string $category): array
    {
        return ['nullable', Rule::exists('presets', 'id')->where(fn ($q) => $q->where('category', $category)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', auth()->id())))];
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Project::TYPES))],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'primary_language' => ['required', Rule::in(array_keys(Project::LANGUAGES))],
            'aspect_ratio' => ['required', Rule::in(Project::ASPECT_RATIOS)],
            'frame_rate' => ['required', 'integer', Rule::in(Project::FRAME_RATES)],
            'genre_preset_id' => $this->presetRule('genre'),
            'target_audience_preset_id' => $this->presetRule('target_audience'),
            'brief_preset_id' => $this->presetRule('project_brief'),
            'visual_approach_preset_id' => $this->presetRule('visual_approach'),
            'target_budget_coins' => ['required', 'integer', 'min:0', 'max:10000000'],
            'target_delivery_date' => ['nullable', 'date'],
            'visibility' => ['required', Rule::in(array_keys(Project::VISIBILITIES))],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'cover_asset_id' => ['nullable', Rule::exists('assets', 'id')->where(fn ($q) => $q->where('project_id', $this->project->id)
                ->where('type', 'image')->where('status', 'approved'))],
        ];
    }

    public function save(): void
    {
        $this->authorize('update', $this->project);
        $data = $this->validate();
        foreach (['genre_preset_id', 'target_audience_preset_id', 'brief_preset_id', 'visual_approach_preset_id', 'target_delivery_date', 'cover_asset_id'] as $k) {
            $data[$k] = $data[$k] ?: null;
        }
        $this->project->update($data);
        Activity::log($this->project, 'project.updated', 'Project settings updated');
        $this->notice = 'Project settings saved.';
    }

    public function deleteProject()
    {
        $this->authorize('delete', $this->project);
        if ($this->project->assets()->where('status', 'approved')->exists()) {
            $this->notice = 'This project contains approved assets. Archive it instead (set status to Archived).';

            return null;
        }
        Activity::log($this->project, 'project.deleted', 'Project moved to trash');
        $this->project->delete(); // soft delete: files are retained

        return $this->redirectRoute('projects.index', navigate: true);
    }

    public function render()
    {
        return view('livewire.projects.edit', [
            'coverChoices' => $this->project->assets()->where('type', 'image')->where('status', 'approved')
                ->orderBy('folder_id')->orderBy('title')->get(['id', 'title', 'context']),
            'cover' => $this->project->refresh()->coverVersion(),
        ]);
    }
}
