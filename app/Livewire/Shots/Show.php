<?php

namespace App\Livewire\Shots;

use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\Project;
use App\Models\Shot;
use App\Models\StoryboardPanel;
use App\Services\Ai\FalClient;
use App\Services\Ai\ShotFrameGenerator;
use App\Services\Shots\ShotDefaults;
use App\Services\Shots\ShotService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Shot detail with the cinematography tools as tabs. The storyboard reference panel
 * is shown beside every tab so it stays visible while framing the shot.
 */
#[Layout('layouts.app')]
#[Title('Shot')]
class Show extends Component
{
    use WithFileUploads;

    public const TABS = [
        'details' => 'Shot details', 'frames' => 'Start & end frames', 'camera' => 'Camera path',
        'lighting' => 'Lighting', 'exposure' => 'False colour / IRE', 'calibration' => 'Calibration',
    ];

    public Project $project;

    public Shot $shot;

    #[Url]
    public string $tab = 'details';

    public array $form = [];

    public array $lighting = [];

    public array $exposure = [];

    public array $calibration = [];

    public $uploadStart;

    public $uploadEnd;

    public array $library = ['start' => '', 'end' => ''];

    public array $ai = ['model' => 'fal-ai/flux-2-pro/edit', 'notes' => ''];

    public string $notice = '';

    public function mount(Project $project, Shot $shot): void
    {
        $this->authorize('view', $project);
        abort_unless($shot->project_id === $project->id, 404);
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'details';
        }
        $this->fillForms();
        $this->ai['model'] = \App\Models\AiModelPreset::pick('frame', \App\Support\Admin\ModelCatalogue::studio('models'), $this->ai['model']);
    }

    private function fillForms(): void
    {
        $s = $this->shot;
        $this->form = [
            'shot_number' => $s->shot_number, 'purpose' => (string) $s->purpose, 'subject' => (string) $s->subject,
            'framing' => $s->framing, 'angle' => $s->angle, 'lens_mm' => (string) ($s->lens_mm ?? ''), 'movement' => $s->movement,
            'duration_seconds' => (string) $s->duration_seconds, 'action' => (string) $s->action, 'dialogue' => (string) $s->dialogue,
            'characters' => implode(', ', $s->characters ?? []), 'director_notes' => (string) $s->director_notes,
        ];
        $this->lighting = $s->lighting ?: ShotDefaults::lightingFor($s->time_of_day, $s->scene?->setting);
        $this->exposure = ($s->exposure ?: []) + ShotDefaults::exposure();
        $this->calibration = ($s->calibration ?: []) + ShotDefaults::calibration($s->framing);
    }

    private function guard(): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $this->notice = '';
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, self::TABS)) {
            $this->tab = $tab;
            $this->resetErrorBag();
            $this->notice = '';
        }
    }

    /* ---------------------------------------------------------------- details */

    public function saveDetails(ShotService $s): void
    {
        $this->guard();
        $this->validate([
            'form.shot_number' => ['required', 'string', 'max:10', 'regex:/^[0-9]+[A-Za-z]?$/'],
            'form.purpose' => ['nullable', 'string', 'max:255'], 'form.subject' => ['nullable', 'string', 'max:255'],
            'form.framing' => ['required', Rule::in(array_keys(StoryboardPanel::FRAMINGS))],
            'form.angle' => ['required', Rule::in(array_keys(StoryboardPanel::ANGLES))],
            'form.lens_mm' => ['nullable', 'numeric', 'between:1,1200'],
            'form.movement' => ['required', Rule::in(array_keys(StoryboardPanel::MOVEMENTS))],
            'form.duration_seconds' => ['required', 'numeric', 'min:0.5', 'max:600'],
            'form.action' => ['nullable', 'string', 'max:2000'], 'form.dialogue' => ['nullable', 'string', 'max:2000'],
            'form.characters' => ['nullable', 'string', 'max:500'], 'form.director_notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['form.shot_number' => 'shot number', 'form.duration_seconds' => 'duration', 'form.lens_mm' => 'lens']);
        $f = $this->form;
        $s->update($this->shot, [
            'shot_number' => strtoupper($f['shot_number']), 'purpose' => trim($f['purpose']) ?: null, 'subject' => trim($f['subject']) ?: null,
            'framing' => $f['framing'], 'angle' => $f['angle'], 'lens_mm' => $f['lens_mm'] === '' ? null : round((float) $f['lens_mm'], 1),
            'movement' => $f['movement'], 'duration_seconds' => (float) $f['duration_seconds'],
            'action' => $f['action'] ?: null, 'dialogue' => $f['dialogue'] ?: null, 'director_notes' => $f['director_notes'] ?: null,
            'characters' => collect(explode(',', $f['characters']))->map(fn ($n) => mb_strtoupper(trim($n)))->filter()->unique()->values()->all(),
        ]);
        $this->shot->refresh();
        $this->notice = 'Shot details saved.';
    }

    /** Suggests a lens for the chosen shot size (starting value). */
    public function suggestLens(): void
    {
        $this->form['lens_mm'] = (string) ShotDefaults::lensFor($this->form['framing']);
    }

    /* ---------------------------------------------------------------- frames */

    public function uploadFrame(string $which, ShotService $s): void
    {
        $this->guard();
        $prop = $which === 'end' ? 'uploadEnd' : 'uploadStart';
        $this->validate([$prop => ['required', 'file']], [], [$prop => 'image']);
        try {
            $s->setFrame($this->shot, $which, $this->{$prop}, auth()->user(), 'Uploaded image');
        } catch (RuntimeException $e) {
            $this->addError($prop, \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->reset($prop);
        $this->shot->refresh();
        $this->notice = Shot::FRAMES[$which].' saved (Draft). Approve it when it is right.';
    }

    public function useLibrary(string $which, ShotService $s): void
    {
        $this->guard();
        $this->validate(["library.{$which}" => ['required', Rule::exists('assets', 'id')->where('project_id', $this->project->id)->where('type', 'image')]], [], ["library.{$which}" => 'image']);
        try {
            $s->useLibraryFrame($this->shot, $which, $this->project->assets()->findOrFail($this->library[$which]));
        } catch (RuntimeException $e) {
            $this->addError("library.{$which}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->library[$which] = '';
        $this->shot->refresh();
        $this->notice = Shot::FRAMES[$which].' linked from the Asset Library.';
    }

    public function clearFrame(string $which, ShotService $s): void
    {
        $this->guard();
        $s->clearFrame($this->shot, $which);
        $this->shot->refresh();
        $this->notice = Shot::FRAMES[$which].' removed from the shot. The image stays in the Asset Library.';
    }

    public function frameStatus(string $which, string $status, ShotService $s): void
    {
        $this->guard();
        try {
            $s->setFrameStatus($this->shot, $which, $status);
        } catch (RuntimeException $e) {
            $this->addError("frame_{$which}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->shot->refresh();
        $this->notice = Shot::FRAMES[$which].' is now '.(\App\Models\Asset::STATUSES[$this->shot->frame($which)?->status] ?? '').'.';
    }

    public function generate(string $which, ShotFrameGenerator $g): void
    {
        $this->guard();
        $this->validate(['ai.model' => ['required', Rule::in(array_keys(\App\Support\Admin\ModelCatalogue::studio('models')))], 'ai.notes' => ['nullable', 'string', 'max:1000']]);
        try {
            $g->start($this->shot, $which === 'end' ? 'end' : 'start', auth()->user(), $this->ai);
        } catch (RuntimeException $e) {
            $this->addError('generate', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'AI '.mb_strtolower(Shot::FRAMES[$which]).' requested. It will appear as a new Draft version.';
    }

    /* ---------------------------------------------------------------- camera path */

    public function saveCameraPath(array $path, ShotService $s): array
    {
        $this->guard();
        $clean = [];
        if (! $this->attempt('camera', function () use ($s, $path, &$clean) {
            $clean = $s->saveCameraPath($this->shot, $path);
        })) {
            return [];
        }
        $this->shot->refresh();
        $this->form['duration_seconds'] = (string) $this->shot->duration_seconds;
        $this->notice = 'Camera path saved ('.count($clean['points']).' positions).';

        return $clean;
    }

    /* ---------------------------------------------------------------- lighting / exposure / calibration */

    public function lightingPreset(string $key): void
    {
        if (isset(ShotDefaults::LIGHTING_PRESETS[$key])) {
            $notes = $this->lighting['notes'] ?? '';
            $this->lighting = ShotDefaults::lightingPreset($key);
            $this->lighting['notes'] = $notes;
        }
    }

    public function saveLighting(ShotService $s): void
    {
        $this->guard();
        if (! $this->attempt('lighting', fn () => $s->saveLighting($this->shot, $this->lighting))) {
            return;
        }
        $this->shot->refresh();
        $this->notice = 'Lighting saved.';
    }

    public function saveExposure(ShotService $s): void
    {
        $this->guard();
        if (! $this->attempt('exposure', fn () => $s->saveExposure($this->shot, $this->exposure))) {
            return;
        }
        $this->shot->refresh();
        $this->notice = 'Exposure targets saved.';
    }

    public function saveCalibration(ShotService $s): void
    {
        $this->guard();
        if (! $this->attempt('calibration', fn () => $s->saveCalibration($this->shot, $this->calibration))) {
            return;
        }
        $this->shot->refresh();
        $this->notice = 'Camera calibration saved.';
    }

    /** Applies the calibration lens to the shot (optional). */
    public function useCalibrationLens(ShotService $s): void
    {
        $this->guard();
        $s->update($this->shot, ['lens_mm' => round((float) $this->calibration['lens_mm'], 1)]);
        $this->shot->refresh();
        $this->form['lens_mm'] = (string) $this->shot->lens_mm;
        $this->notice = 'Shot lens set to '.$this->shot->lens_mm.' mm.';
    }

    /** Runs a service save and shows its validation errors under the bound fields (e.g. lighting.foreground.key_kelvin). */
    private function attempt(string $prefix, callable $fn): bool
    {
        try {
            $fn();

            return true;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($prefix === 'camera' ? 'camera' : "{$prefix}.{$key}", $messages[0]);
            }
        } catch (RuntimeException $e) {
            $this->addError($prefix, \App\Support\ProviderText::neutral($e->getMessage()));
        }

        return false;
    }

    /* ---------------------------------------------------------------- review */

    public function setStatus(string $status, ShotService $s): void
    {
        $this->guard();
        try {
            $s->setStatus($this->shot, $status);
        } catch (RuntimeException $e) {
            $this->addError('status', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->shot->refresh();
        $this->notice = 'Shot is now '.$this->shot->statusLabel().'.';
    }

    public function render()
    {
        $this->shot->load(['panel.asset.currentVersion', 'panel.storyboard', 'scene', 'startFrame.currentVersion', 'startFrame.versions', 'endFrame.currentVersion', 'endFrame.versions', 'storyboard']);
        $list = $this->project->shots()->get(['id', 'position'])->values();
        $i = $list->search(fn ($x) => $x->id === $this->shot->id);
        $g = app(ShotFrameGenerator::class);
        $generations = $this->tab === 'frames' ? $this->shot->generations()->limit(8)->get() : collect();
        $refIds = $g->referenceIds($this->shot, 'start');
        $price = \App\Services\Generation\GenerationService::imageEstimate($this->ai['model'], count($refIds));
        $charRefIds = array_values(array_diff($refIds, [$this->shot->panel?->asset_id]));
        $fov = ShotDefaults::fieldOfView($this->calibration);
        $exposureSource = $this->shot->startFrame?->currentVersion ?? $this->shot->panel?->asset?->currentVersion;

        return view('livewire.shots.show', [
            'prev' => $i > 0 ? $list[$i - 1] : null,
            'next' => $i !== false && $i < $list->count() - 1 ? $list[$i + 1] : null,
            'panel' => $this->shot->panel,
            'characterRefs' => Asset::with('currentVersion')->whereIn('id', $charRefIds)->get(),
            'libraryImages' => $this->tab === 'frames' ? $this->project->assets()->where('type', 'image')->orderBy('title')->get(['id', 'title']) : collect(),
            'aiReady' => FalClient::configured(),
            'models' => \App\Support\Admin\ModelCatalogue::studio('models'),
            'promptStart' => $this->tab === 'frames' ? $g->buildPrompt($this->shot, 'start', $this->ai['notes']) : '',
            'generations' => $generations,
            'running' => $generations->contains(fn (AiGeneration $x) => $x->isRunning()),
            'estimate' => is_numeric($price) ? (float) $price : null,
            'fov' => $fov,
            'exposureSource' => $exposureSource,
            'cameraPath' => $this->shot->camera_path ?: ShotDefaults::cameraPath($this->shot->movement, ShotDefaults::distanceFor($this->shot->framing), $this->shot->duration_seconds),
            'pathPresets' => collect(ShotDefaults::PATH_PRESETS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label,
                'path' => ShotDefaults::cameraPath($key, (float) ($this->calibration['subject_distance_m'] ?? ShotDefaults::distanceFor($this->shot->framing)), $this->shot->duration_seconds)])->values(),
        ]);
    }
}
