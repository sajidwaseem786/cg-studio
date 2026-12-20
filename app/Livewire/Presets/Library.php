<?php

namespace App\Livewire\Presets;

use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\Shot;
use App\Services\Shots\ShotService;
use App\Support\CameraPresetMap;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Preset Settings — the creative preset library of the V1.23 prototype:
 * categories → controls (fields) → visual preset cards; standard presets are free,
 * custom presets are authored here only and can be shared with other users.
 */
#[Layout('layouts.app')]
#[Title('Preset Settings')]
class Library extends Component
{
    use WithFileUploads;

    public const MEDIA_RULES = [
        'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        'audio' => ['nullable', 'file', 'mimes:mp3,wav,m4a,aac,ogg', 'max:20480'],
        'video' => ['nullable', 'file', 'mimes:mp4,mov,webm', 'max:51200'],
    ];

    #[Url(as: 'category')]
    public string $cat = 'camera';

    #[Url(as: 'control')]
    public string $field = 'camera|angle';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $manage = false;

    public string $manageFilter = 'mine';

    public string $manageSearch = '';

    public ?int $detailId = null;

    /** null = no form open; otherwise the custom preset being created / edited. */
    public ?array $form = null;

    /** New reference media for the preset being edited. */
    public array $uploads = ['image' => null, 'audio' => null, 'video' => null];

    /** Shot of the active project that camera presets are applied to. */
    public string $targetShot = '';

    /** null = closed; otherwise the "Save current Director Vision as preset" form. */
    public ?array $profile = null;

    public function mount(): void
    {
        if (! isset(LibraryPreset::CATEGORIES[$this->cat])) {
            $this->cat = 'camera';
        }
        // "＋ Custom" next to a field opens the create form for that field's control.
        if (request()->boolean('create')) {
            $this->create();
        }
    }

    public function setCategory(string $cat): void
    {
        if (! isset(LibraryPreset::CATEGORIES[$cat])) {
            return;
        }
        $this->cat = $cat;
        $this->field = $cat === 'camera' ? 'camera|angle' : '';
        $this->search = '';
        $this->form = null;
        $this->manage = false;
    }

    public function showMovements(): void
    {
        $this->setCategory('camera');
        $this->field = 'camera|movement';
    }

    public function openDetail(int $id): void
    {
        $this->detailId = $this->visible()->whereKey($id)->value('id');
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function create(): void
    {
        $field = $this->field ?: $this->controls()->keys()->first();
        $this->form = ['id' => null, 'field' => $field, 'name' => '', 'tags' => '', 'value' => ''];
        $this->uploads = ['image' => null, 'audio' => null, 'video' => null];
        $this->manage = false;
    }

    public function cloneDetail(): void
    {
        $p = $this->visible()->find($this->detailId);
        if (! $p) {
            return;
        }
        $this->cat = $p->category;
        $this->field = $p->field;
        $this->form = ['id' => null, 'field' => $p->field, 'name' => $p->name.' variation', 'tags' => implode(', ', $p->tags ?? []), 'value' => $p->value];
        $this->detailId = null;
        $this->manage = false;
    }

    public function edit(int $id): void
    {
        $p = $this->owned()->findOrFail($id);
        $this->cat = $p->category;
        $this->field = $p->field;
        $this->form = ['id' => $p->id, 'field' => $p->field, 'name' => $p->name, 'tags' => implode(', ', $p->tags ?? []), 'value' => $p->value];
        $this->uploads = ['image' => null, 'audio' => null, 'video' => null];
        $this->detailId = null;
        $this->manage = false;
    }

    public function cancel(): void
    {
        $this->form = null;
    }

    public function save(): void
    {
        $controls = $this->formControls();
        $this->validate([
            'form.field' => ['required', \Illuminate\Validation\Rule::in($controls->keys()->all())],
            'form.name' => ['required', 'string', 'max:120'],
            'form.tags' => ['nullable', 'string', 'max:300'],
            'form.value' => ['required', 'string', 'max:5000'],
            'uploads.image' => self::MEDIA_RULES['image'], 'uploads.audio' => self::MEDIA_RULES['audio'], 'uploads.video' => self::MEDIA_RULES['video'],
        ], [], ['uploads.image' => 'reference image', 'uploads.audio' => 'reference audio', 'uploads.video' => 'reference video', 'form.field' => 'control', 'form.name' => 'preset name', 'form.value' => 'creative instruction']);

        $data = [
            'category' => LibraryPreset::where('field', $this->form['field'])->value('category') ?? $this->cat,
            'field' => $this->form['field'],
            'field_label' => $controls[$this->form['field']],
            'name' => trim($this->form['name']),
            'value' => trim($this->form['value']),
            'tags' => collect(explode(',', $this->form['tags'] ?? ''))->map(fn ($t) => trim($t))->filter()->unique()->values()->all() ?: null,
        ];
        $preset = $this->form['id']
            ? tap($this->owned()->findOrFail($this->form['id']))->update($data)
            : LibraryPreset::create($data + ['user_id' => auth()->id(), 'position' => (int) $this->owned()->max('position') + 1]);
        $media = $preset->media ?? [];
        foreach ($this->uploads as $kind => $file) {
            if ($file) {
                $preset->deleteMedia($kind);
                $media[$kind] = $file->store('preset-media/'.auth()->id(), 'local');
            }
        }
        $preset->update(['media' => $media ?: null]);
        $this->uploads = ['image' => null, 'audio' => null, 'video' => null];
        $this->field = $data['field'];
        $this->form = null;
        session()->flash('status', 'Custom preset saved · '.$data['name']);
    }

    public function removeMedia(string $kind): void
    {
        $p = $this->owned()->findOrFail($this->form['id'] ?? 0);
        $p->deleteMedia($kind);
        $media = $p->media ?? [];
        unset($media[$kind]);
        $p->update(['media' => $media ?: null]);
    }

    /** Applies the open camera preset (or Director Vision profile) to the chosen shot, then opens Director Vision. */
    public function applyToShot(ShotService $s)
    {
        $preset = $this->visible()->find($this->detailId);
        $shot = $this->shotFor($this->targetShot);
        if (! $preset || ! $shot || ! str_starts_with($preset->field, 'camera|')) {
            $this->addError('targetShot', 'Choose a shot of the active project first.');

            return null;
        }
        $this->authorize('update', $shot->project);
        $c = CameraPresetMap::changes($preset, $shot);
        if ($c['details']) {
            $s->update($shot, $c['details']);
        }
        if ($c['lighting']) {
            $s->saveLighting($shot, $c['lighting']);
        }
        if ($c['exposure']) {
            $s->saveExposure($shot, $c['exposure']);
        }
        session()->flash('status', $c['summary'].' applied to shot '.$shot->code().'.');

        return $this->redirect(route('shots.show', [$shot->project, $shot, 'tab' => $c['lighting'] ? 'lighting' : 'details']), navigate: true);
    }

    public function openProfile(): void
    {
        $this->profile = ['shot' => $this->targetShot, 'name' => '', 'public' => false];
        $this->detailId = null;
    }

    /** "Save current Director Vision as preset": stores a shot's camera, lens, lighting and exposure as a reusable profile. */
    public function saveProfile(): void
    {
        $this->validate([
            'profile.shot' => ['required'], 'profile.name' => ['required', 'string', 'max:120'],
        ], [], ['profile.shot' => 'shot', 'profile.name' => 'profile name']);
        $shot = $this->shotFor($this->profile['shot']);
        if (! $shot) {
            $this->addError('profile.shot', 'Choose a shot of the active project.');

            return;
        }
        LibraryPreset::create([
            'user_id' => auth()->id(), 'category' => 'camera', 'field' => 'camera|profile', 'field_label' => 'Director Vision profile',
            'name' => trim($this->profile['name']), 'value' => CameraPresetMap::describe($shot),
            'meta' => ['framing' => $shot->framing, 'angle' => $shot->angle, 'movement' => $shot->movement, 'lens_mm' => $shot->lens_mm,
                'lighting' => $shot->lighting, 'exposure' => $shot->exposure, 'from_shot' => $shot->code()],
            'is_public' => (bool) $this->profile['public'], 'position' => (int) $this->owned()->max('position') + 1,
        ]);
        session()->flash('status', 'Director Vision profile saved · '.trim($this->profile['name']));
        $this->profile = null;
    }

    private function activeProject(): ?Project
    {
        return session('cg_active_project') ? Project::where('user_id', auth()->id())->find(session('cg_active_project')) : null;
    }

    private function shotFor($id): ?Shot
    {
        $p = $this->activeProject();

        return $p && $id !== '' ? $p->shots()->find((int) $id) : null;
    }

    public function togglePublic(int $id): void
    {
        $p = $this->owned()->findOrFail($id);
        try {
            $p->update(['is_public' => ! $p->is_public]);
        } catch (\RuntimeException $e) {
            session()->flash('status', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        session()->flash('status', $p->is_public ? '“'.$p->name.'” submitted for public sharing — it appears to other users after moderation.' : '“'.$p->name.'” is private again.');
    }

    public function delete(int $id): void
    {
        $p = $this->owned()->findOrFail($id);
        $p->deleteMedia();
        $p->delete();
        if ($this->detailId === $id) {
            $this->detailId = null;
        }
    }

    private function owned()
    {
        return LibraryPreset::where('user_id', auth()->id());
    }

    private function visible()
    {
        return LibraryPreset::query()->visibleTo(auth()->id());
    }

    /** Controls the open form may target: those of the preset's category (a saved profile stays a profile). */
    private function formControls()
    {
        $editing = $this->form['id'] ? $this->owned()->find($this->form['id']) : null;
        if ($editing?->field === 'camera|profile') {
            return collect(['camera|profile' => 'Director Vision profile']);
        }

        return $this->controls($editing?->category ?? $this->cat);
    }

    /** Controls of a category: [field => label], camera controls first, in library order. */
    private function controls(?string $cat = null)
    {
        if (($cat ?? $this->cat) === \App\Services\Voice\VoiceStudio::PRESET_CATEGORY) {
            return collect(\App\Services\Voice\VoiceStudio::PRESET_FIELDS); // I12: identity / performance / combined
        }

        return LibraryPreset::whereNull('user_id')->where('category', $cat ?? $this->cat)
            ->selectRaw('field, MIN(field_label) as label, MIN(position) as pos, MIN(id) as first_id')
            ->groupBy('field')->get()
            ->sortBy(fn ($r) => [str_starts_with($r->field, 'camera|') ? 0 : 1, $r->first_id])
            ->mapWithKeys(fn ($r) => [$r->field => $r->label]);
    }

    public function render()
    {
        $controls = $this->controls();
        if ($this->field !== '' && ! $controls->has($this->field)) {
            $this->field = '';
        }
        $shown = $this->field !== '' ? [$this->field] : $controls->keys()->all();

        $presets = $this->visible()->where('category', $this->cat)->whereIn('field', $shown)
            ->when($this->search !== '', function ($q) {
                $s = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('value', 'like', $s)->orWhere('tags', 'like', $s));
            })
            ->orderByRaw('user_id is not null')->orderBy('id')->get()->groupBy('field');

        $mine = $this->manage
            ? LibraryPreset::where(fn ($q) => $this->manageFilter === 'public' ? $q->where(fn ($w) => $w->where('is_public', true)->where('moderation_status', 'public')->orWhere(fn ($o) => $o->where('user_id', auth()->id())->where('is_public', true))) : $q->where('user_id', auth()->id()))
                ->when($this->manageSearch !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->manageSearch.'%')->orWhere('tags', 'like', '%'.$this->manageSearch.'%')))
                ->latest('updated_at')->get()
            : collect();

        $project = $this->activeProject();
        $shots = $project ? $project->shots()->orderBy('position')->get() : collect();
        $shot = $shots->first();
        if ($this->targetShot === '' && $shot) {
            $this->targetShot = (string) $shot->id;
        }

        return view('livewire.presets.library', [
            'categories' => \App\Services\Voice\VoiceStudio::enabled() ? LibraryPreset::CATEGORIES : array_diff_key(LibraryPreset::CATEGORIES, ['character_voice' => 1]),
            'controls' => $controls,
            'groups' => collect($shown)->filter(fn ($f) => $presets->has($f))->mapWithKeys(fn ($f) => [$f => $presets[$f]]),
            'formControls' => $this->form ? $this->formControls() : collect(),
            'detail' => $this->detailId ? $this->visible()->find($this->detailId) : null,
            'mine' => $mine,
            'project' => $project,
            'shots' => $shots,
            'profiles' => $this->cat === 'camera' && ! $this->manage
                ? $this->visible()->where('field', 'camera|profile')
                    ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))->latest()->get()
                : collect(),
            'directorVision' => $shot ? route('shots.show', [$project, $shot, 'tab' => 'camera']) : null,
        ]);
    }
}
