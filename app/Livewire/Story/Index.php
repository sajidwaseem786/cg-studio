<?php

namespace App\Livewire\Story;

use App\Models\Activity;
use App\Models\Project;
use App\Models\ProjectStory;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Story & Synopsis (prototype V1.23 page 13): logline, synopsis, themes and creative direction,
 * plus the story development brief. Versioned; approving marks the Story stage approved.
 */
#[Layout('layouts.app')]
#[Title('Story & Synopsis')]
class Index extends Component
{
    use WithFileUploads;

    public Project $project;

    public array $form = [];

    public $import = null;

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        $this->fill_();
    }

    private function fill_(): void
    {
        $s = $this->project->story();
        $this->form = collect(ProjectStory::FIELDS)->mapWithKeys(fn ($f) => [$f => (string) ($s?->{$f} ?? '')])->all();
        $this->form['structure'] = $this->form['structure'] ?: 'Three act';
        $this->form['genre'] = $this->form['genre'] ?: $this->defaultGenre();
        $this->form['working_title'] = $this->form['working_title'] ?: '';
        $this->form['direction'] = $this->form['direction'] ?: 'intimate';
    }

    private function defaultGenre(): string
    {
        $name = (string) $this->project->genre?->name;

        return collect(ProjectStory::GENRES)->first(fn ($g) => stripos($name, $g) !== false) ?? 'Drama';
    }

    public function setDirection(string $key): void
    {
        if (isset(ProjectStory::DIRECTIONS[$key])) {
            $this->form['direction'] = $key;
        }
    }

    private function rules(): array
    {
        return [
            'form.logline' => ['nullable', 'string', 'max:500'],
            'form.synopsis' => ['nullable', 'string', 'max:10000'],
            'form.themes' => ['nullable', 'string', 'max:500'],
            'form.direction' => ['required', Rule::in(array_keys(ProjectStory::DIRECTIONS))],
            'form.working_title' => ['nullable', 'string', 'max:150'],
            'form.genre' => ['required', Rule::in(ProjectStory::GENRES)],
            'form.tone' => ['nullable', 'string', 'max:255'],
            'form.audience' => ['nullable', 'string', 'max:255'],
            'form.theme_message' => ['nullable', 'string', 'max:5000'],
            'form.structure' => ['required', Rule::in(ProjectStory::STRUCTURES)],
            'form.beats' => ['nullable', 'string', 'max:10000'],
            'form.constraints' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** Saves into the current draft, or starts a new draft version when the latest one is approved. */
    public function save(): ?ProjectStory
    {
        $this->authorize('update', $this->project);
        $this->validate($this->rules(), [], ['form.working_title' => 'working title', 'form.theme_message' => 'themes and message', 'form.constraints' => 'creative restrictions']);
        $data = collect($this->form)->only(ProjectStory::FIELDS)->map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v)->all();
        $latest = $this->project->story();

        if ($latest && $latest->status === 'draft') {
            $latest->update($data);
            $story = $latest;
        } else {
            if ($latest && collect($data)->every(fn ($v, $k) => $v == $latest->{$k})) {
                $this->notice = 'No changes — version '.$latest->version.' stays approved.';

                return $latest;
            }
            $story = $this->project->stories()->create($data + ['version' => ($latest?->version ?? 0) + 1, 'status' => 'draft']);
            if ($latest) {
                // A changed story needs a new approval.
                $this->project->stages()->where('stage', 'story')->update(['status' => 'pending', 'approved_at' => null]);
            }
        }
        Activity::log($this->project, 'story.saved', 'Story & Synopsis saved (version '.$story->version.')');
        $this->notice = 'Story saved · version '.$story->version.' · draft.';

        return $story;
    }

    public function approve(): void
    {
        $story = $this->save();
        $this->resetErrorBag();
        if (! $story || trim((string) $story->logline) === '' || trim((string) $story->synopsis) === '') {
            $this->addError('form.logline', 'Add a logline and a synopsis before approving the story.');

            return;
        }
        $story->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        $this->project->stages()->where('stage', 'story')->update(['status' => 'approved', 'approved_at' => now()]);
        Activity::log($this->project, 'story.approved', 'Story & Synopsis version '.$story->version.' approved');
        $this->notice = 'Story version '.$story->version.' approved.';
    }

    public function resetForm(): void
    {
        $this->resetErrorBag();
        $this->fill_();
        $this->notice = 'Unsaved changes discarded.';
    }

    public function export()
    {
        $data = ['project' => $this->project->title, 'version' => $this->project->story()?->version] + collect($this->form)->only(ProjectStory::FIELDS)->all();

        return response()->streamDownload(fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            \Illuminate\Support\Str::slug($this->project->title).'-story.json', ['Content-Type' => 'application/json']);
    }

    /** Import story brief (TXT): "Logline:", "Synopsis:", "Themes:"… headings; plain text becomes the synopsis. */
    public function updatedImport(): void
    {
        $this->validate(['import' => ['file', 'mimes:txt', 'max:512']], [], ['import' => 'story brief']);
        $text = str_replace("\r\n", "\n", (string) file_get_contents($this->import->getRealPath()));
        $this->import = null;
        $map = ['logline' => 'logline', 'synopsis' => 'synopsis', 'themes' => 'themes', 'working title' => 'working_title', 'title' => 'working_title',
            'tone' => 'tone', 'mood' => 'tone', 'audience' => 'audience', 'themes and message' => 'theme_message', 'message' => 'theme_message',
            'beats' => 'beats', 'story beats' => 'beats', 'major story beats' => 'beats', 'constraints' => 'constraints', 'restrictions' => 'constraints'];
        $found = 0;
        $parts = preg_split('/^([A-Za-z ]{3,30}):[ \t]*/m', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($i = 1; $i < count($parts) - 1; $i += 2) {
            $key = $map[strtolower(trim($parts[$i]))] ?? null;
            if ($key) {
                $this->form[$key] = trim($parts[$i + 1]);
                $found++;
            }
        }
        if (! $found && trim($text) !== '') {
            $this->form['synopsis'] = trim($text);
            $found = 1;
        }
        $this->notice = $found ? "Story brief imported ({$found} field".($found > 1 ? 's' : '').'). Review, then Save.' : 'The file is empty.';
    }

    public function render()
    {
        $story = $this->project->story();

        return view('livewire.story.index', [
            'story' => $story,
            'stage' => $this->project->stages()->where('stage', 'story')->first(),
            'canEdit' => auth()->user()->can('update', $this->project),
        ]);
    }
}
