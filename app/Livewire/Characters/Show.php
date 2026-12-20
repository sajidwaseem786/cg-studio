<?php

namespace App\Livewire\Characters;

use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Character;
use App\Models\CharacterReference;
use App\Models\Project;
use App\Services\Ai\CharacterImageGenerator;
use App\Services\Ai\FalClient;
use App\Services\Characters\CharacterService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

#[Layout('layouts.app')]
#[Title('Character')]
class Show extends Component
{
    use WithFileUploads;

    public Project $project;

    public Character $character;

    #[Url]
    public string $tab = 'profile';

    public string $notice = '';

    // Profile
    public array $profile = [];

    // References
    public $upload;

    public string $uploadRole = 'portrait_front';

    public string $uploadLook = '';

    public bool $consent = false;

    public string $libraryAsset = '';

    public string $libraryRole = 'other';

    public string $refLookFilter = '';

    // Looks
    public ?int $editLook = null;

    public array $look = [];

    // Generation
    public array $gen = ['model' => 'fal-ai/flux-2-pro/edit', 'view' => 'three_quarter', 'look' => '', 'image_size' => 'portrait_4_3', 'variations' => 2, 'notes' => '', 'refs' => []];

    public function mount(Project $project, Character $character): void
    {
        $this->authorize('view', $project);
        abort_unless($character->project_id === $project->id, 404);
        if (! in_array($this->tab, ['profile', 'references', 'looks', 'continuity', 'generate', 'approve'], true)) {
            $this->tab = 'profile';
        }
        $this->fillProfile();
        // Starting model and number of variations from AI Generation Presets (character identity).
        $this->gen['model'] = \App\Models\AiModelPreset::pick('character', \App\Support\Admin\ModelCatalogue::studio('models'), $this->gen['model']);
        $outputs = \App\Models\AiModelPreset::where('user_id', auth()->id())->where('task', 'character')->first()?->settings['outputs'] ?? null;
        if ($outputs) {
            $this->gen['variations'] = max(1, min((int) config('cgstudio.ai.max_variations', 4), (int) $outputs));
        }
        $this->gen['look'] = (string) ($character->looks()->where('is_default', true)->value('id') ?? '');
        $this->gen['refs'] = $character->references()->where('is_primary', true)->pluck('asset_id')->map(fn ($id) => (string) $id)->all();
    }

    private function fillProfile(): void
    {
        $this->profile = $this->character->only(['name', 'role', 'age_range', 'description', 'personality', 'appearance', 'continuity_notes']);
        $this->profile = array_map(fn ($v) => (string) $v, $this->profile);
    }

    private function guard(): void
    {
        $this->authorize('update', $this->project);
    }

    // ------------------------------------------------------------------ profile

    public function saveProfile(): void
    {
        $this->guard();
        $this->profile['name'] = CharacterService::displayName($this->profile['name'] ?? '');
        $this->validate([
            'profile.name' => ['required', 'string', 'max:100', Rule::unique('characters', 'name')->where('project_id', $this->project->id)->ignore($this->character->id)],
            'profile.role' => ['required', Rule::in(array_keys(Character::ROLES))],
            'profile.age_range' => ['nullable', 'string', 'max:40'],
            'profile.description' => ['nullable', 'string', 'max:3000'],
            'profile.personality' => ['nullable', 'string', 'max:3000'],
            'profile.appearance' => ['nullable', 'string', 'max:3000'],
            'profile.continuity_notes' => ['nullable', 'string', 'max:3000'],
        ], [], ['profile.name' => 'name']);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $this->profile);
        $renamed = $data['name'] !== $this->character->name;
        // Editing an approved identity sends it back for review.
        if ($this->character->status === 'approved') {
            $data['status'] = 'under_review';
            $data['approved_at'] = null;
        }
        $this->character->update($data);
        if ($renamed && $this->character->folder) {
            $this->character->folder->update(['name' => CharacterService::displayName($data['name'])]);
        }
        Activity::log($this->project, 'character.updated', "Profile of {$this->character->name} updated");
        $this->notice = 'Profile saved.'.(isset($data['status']) ? ' The character went back to review because the approved identity changed.' : '');
    }

    // ------------------------------------------------------------------ references

    public function uploadReference(CharacterService $service): void
    {
        $this->guard();
        $this->validate([
            'upload' => ['required', 'file'],
            'uploadRole' => ['required', Rule::in(array_keys(CharacterReference::ROLES))],
            'uploadLook' => ['nullable', Rule::exists('character_looks', 'id')->where('character_id', $this->character->id)],
        ], [], ['upload' => 'image']);
        try {
            $ref = $service->upload($this->character, $this->upload, $this->uploadRole, $this->uploadLook ? $this->character->looks()->find($this->uploadLook) : null, $this->consent, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('upload', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->reset('upload', 'consent');
        $this->notice = $ref->roleLabel().' added.';
    }

    public function addFromLibrary(CharacterService $service): void
    {
        $this->guard();
        $this->validate([
            'libraryAsset' => ['required', Rule::exists('assets', 'id')->where('project_id', $this->project->id)->where('type', 'image')],
            'libraryRole' => ['required', Rule::in(array_keys(CharacterReference::ROLES))],
        ], [], ['libraryAsset' => 'image']);
        try {
            $service->attach($this->character, $this->project->assets()->findOrFail($this->libraryAsset), $this->libraryRole,
                $this->uploadLook ? $this->character->looks()->find($this->uploadLook) : null, 'library', $this->consent, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('libraryAsset', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->reset('libraryAsset', 'consent');
        $this->notice = 'Image linked from the Asset Library.';
    }

    public function updateReference(int $id, string $field, $value = null): void
    {
        $service = app(CharacterService::class);
        $this->guard();
        $ref = $this->character->references()->findOrFail($id);
        if ($field === 'role' && array_key_exists($value, CharacterReference::ROLES)) {
            if ($value === 'user_photo' && ! $ref->consent_confirmed_at) {
                $this->addError('refs', 'A photo of a real person needs permission: re-add it with the permission box ticked.');

                return;
            }
            $ref->update(['role' => $value]);
        } elseif ($field === 'look') {
            $look = $value ? $this->character->looks()->findOrFail($value) : null;
            $ref->update(['character_look_id' => $look?->id, 'is_primary' => false]);
        } elseif ($field === 'primary') {
            $service->setPrimary($ref);
        }
        $this->notice = 'Reference updated.';
    }

    public function removeReference(int $id): void
    {
        $this->guard();
        $ref = $this->character->references()->findOrFail($id);
        $ref->delete();
        $this->notice = 'Removed from this character. The image is still in the Asset Library.';
    }

    // ------------------------------------------------------------------ looks

    public function startLook(?int $id = null): void
    {
        $this->editLook = $id ?? 0;
        $l = $id ? $this->character->looks()->findOrFail($id) : null;
        $this->look = [
            'name' => (string) ($l?->name ?? ''), 'description' => (string) ($l?->description ?? ''), 'wardrobe' => (string) ($l?->wardrobe ?? ''),
            'hair' => (string) ($l?->hair ?? ''), 'makeup' => (string) ($l?->makeup ?? ''), 'accessories' => (string) ($l?->accessories ?? ''),
            'facial_hair' => (string) ($l?->facial_hair ?? ''), 'conditions' => (string) ($l?->conditions ?? ''), // V1.41.2 AM-035
            'scenes' => array_map('strval', $l?->scenes ?? []),
        ];
        $this->resetValidation();
    }

    public function saveLook(): void
    {
        $this->guard();
        $this->validate([
            'look.name' => ['required', 'string', 'max:100', Rule::unique('character_looks', 'name')->where('character_id', $this->character->id)->ignore($this->editLook ?: null)],
            'look.description' => ['nullable', 'string', 'max:2000'],
            'look.wardrobe' => ['nullable', 'string', 'max:2000'],
            'look.hair' => ['nullable', 'string', 'max:1000'],
            'look.makeup' => ['nullable', 'string', 'max:1000'],
            'look.accessories' => ['nullable', 'string', 'max:1000'],
            'look.facial_hair' => ['nullable', 'string', 'max:191'],
            'look.conditions' => ['nullable', 'string', 'max:255'],
            'look.scenes' => ['array'],
        ], [], ['look.name' => 'look name']);
        $data = collect($this->look)->except('scenes')->map(fn ($v) => $v === '' ? null : $v)->all();
        $data['scenes'] = array_values(array_unique(array_map('strval', $this->look['scenes'] ?? [])));
        if ($this->editLook) {
            $l = $this->character->looks()->findOrFail($this->editLook);
            $changed = collect(['wardrobe', 'hair', 'facial_hair', 'makeup', 'accessories', 'conditions'])->contains(fn ($k) => ($l->{$k} ?? null) !== $data[$k]);
            if ($changed && $l->status === 'approved') {
                $data['status'] = 'under_review';
                $data['approved_at'] = null;
            }
            $l->update($data);
        } else {
            $this->character->looks()->create($data + ['position' => (int) $this->character->looks()->max('position') + 1]);
        }
        Activity::log($this->project, 'character.look', "{$this->character->name}: look “{$data['name']}” saved");
        $this->editLook = null;
        $this->notice = 'Look saved.';
    }

    public function deleteLook(int $id): void
    {
        $this->guard();
        $l = $this->character->looks()->findOrFail($id);
        if ($l->is_default) {
            $this->addError('looks', 'The default look cannot be deleted.');

            return;
        }
        $l->delete(); // its references stay with the character (look cleared)
        $this->notice = "Look “{$l->name}” deleted. Its images stay with the character.";
    }

    public function makeDefault(int $id): void
    {
        $this->guard();
        $this->character->looks()->update(['is_default' => false]);
        $this->character->looks()->findOrFail($id)->update(['is_default' => true]);
        $this->notice = 'Default look changed.';
    }

    public function approveLook(int $id, CharacterService $service): void
    {
        $this->guard();
        try {
            $service->approveLook($this->character->looks()->findOrFail($id), auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('looks', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'Look approved. Its main reference image is now approved in the Asset Library.';
    }

    /** V1.41.2 AM-035: pending replacement, shown with the affected scenes / shots until confirmed. */
    public ?array $pendingAssign = null;

    public function assignLook(string $scene, string $lookId, bool $confirmed = false): void
    {
        $this->assignTo('scene', $scene, $lookId, $confirmed);
    }

    public function assignShotLook(string $shotId, string $lookId, bool $confirmed = false): void
    {
        $this->assignTo('shot', $shotId, $lookId, $confirmed);
    }

    private function assignTo(string $scope, string $key, string $lookId, bool $confirmed): void
    {
        $this->guard();
        $svc = app(\App\Services\Characters\LookService::class);
        $this->pendingAssign = null;
        if ($lookId === '') {
            $svc->unassign(auth()->user(), $this->character, $scope, $key);
            $this->notice = 'Look assignment removed; the '.($scope === 'shot' ? 'scene or default look' : 'default look').' applies.';

            return;
        }
        try {
            $r = $svc->assign(auth()->user(), $this->character->looks()->findOrFail((int) $lookId), $scope, [$key], $confirmed);
        } catch (RuntimeException $e) {
            $this->addError('looks', $e->getMessage());

            return;
        }
        if (! $r['saved']) {
            $this->pendingAssign = ['scope' => $scope, 'key' => $key, 'look' => $lookId, 'affected' => $r['affected']];

            return;
        }
        $this->notice = 'Look assigned for '.($scope === 'shot' ? 'the shot' : "scene {$key}").'. The character identity is unchanged.';
    }

    public function confirmAssign(): void
    {
        if ($p = $this->pendingAssign) {
            $this->assignTo($p['scope'], $p['key'], $p['look'], true);
        }
    }

    public function duplicateLook(int $id): void
    {
        $this->guard();
        $copy = app(\App\Services\Characters\LookService::class)->duplicate(auth()->user(), $this->character->looks()->findOrFail($id));
        $this->notice = "Look duplicated as “{$copy->name}”.";
    }

    // ------------------------------------------------------------------ approval

    public function setStatus(string $status, CharacterService $service): void
    {
        $this->guard();
        abort_unless(array_key_exists($status, Character::STATUSES), 422);
        try {
            $service->setStatus($this->character, $status, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('approve', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = 'Character is now '.$this->character->statusLabel().'.';
    }

    // ------------------------------------------------------------------ AI generation

    public function generate(CharacterImageGenerator $generator): void
    {
        $this->guard();
        $this->validate([
            'gen.model' => ['required', Rule::in(array_keys(\App\Support\Admin\ModelCatalogue::studio('models')))],
            'gen.view' => ['required', Rule::in(array_keys(CharacterReference::ROLES))],
            'gen.look' => ['nullable', Rule::exists('character_looks', 'id')->where('character_id', $this->character->id)],
            'gen.image_size' => ['required', Rule::in(array_keys(config('cgstudio.ai.image_sizes')))],
            'gen.variations' => ['required', 'integer', 'min:1', 'max:'.config('cgstudio.ai.max_variations')],
            'gen.notes' => ['nullable', 'string', 'max:1000'],
            'gen.refs' => ['array'],
        ]);
        try {
            $jobs = $generator->start($this->character, $this->gen['look'] ? $this->character->looks()->find($this->gen['look']) : null, auth()->user(), [
                'model' => $this->gen['model'], 'view' => $this->gen['view'], 'image_size' => $this->gen['image_size'],
                'variations' => (int) $this->gen['variations'], 'notes' => $this->gen['notes'], 'reference_asset_ids' => $this->gen['refs'],
            ]);
        } catch (RuntimeException $e) {
            $this->addError('generate', \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = count($jobs).' image(s) requested. Results arrive as Draft references for review.';
    }

    public function cancelGeneration(int $id, FalClient $fal): void
    {
        $this->guard();
        $g = $this->character->generations()->findOrFail($id);
        if ($g->isRunning()) {
            if ($g->cancel_url) {
                try {
                    $fal->cancel($g->cancel_url);
                } catch (\Throwable) {
                    // best effort
                }
            }
            $g->update(['status' => 'cancelled', 'finished_at' => now()]);
        }
    }

    public function render()
    {
        $generator = app(CharacterImageGenerator::class);
        $c = $this->character->load(['references.asset.currentVersion', 'references.look', 'looks.references.asset.currentVersion']);
        $data = ['looks' => $c->looks, 'references' => $c->references];

        if ($this->tab === 'references') {
            $data['libraryImages'] = $this->project->assets()->where('type', 'image')->whereNotIn('id', $c->references->pluck('asset_id'))->orderBy('title')->get(['id', 'title']);
        }
        if ($this->tab === 'continuity' || $this->tab === 'looks') {
            $data['scenes'] = $c->scenes();
        }
        if ($this->tab === 'continuity') {
            // V1.41.2 AM-035: per-shot appearance (shot → scene → default) for the shots this character is in.
            $name = mb_strtoupper($c->name);
            $looksSvc = app(\App\Services\Characters\LookService::class);
            $data['shotRows'] = $this->project->shots()->orderBy('position')->get()
                ->filter(fn ($s) => collect($s->characters ?? [])->contains(fn ($n) => mb_strtoupper(trim($n)) === $name))
                ->map(fn ($s) => ['shot' => $s, 'effective' => $looksSvc->effective($c, $s)])->values();
            $data['rows'] = app(CharacterService::class)->continuity($c);
            $analysis = $this->project->approvedAnalysis;
            $data['notes'] = $analysis ? $analysis->continuityNotes()->with('scene')->get()
                ->filter(fn ($n) => mb_strtoupper((string) $n->subject) === mb_strtoupper($c->name) || str_contains(mb_strtoupper($n->note), mb_strtoupper($c->name)))->values() : collect();
        }
        if ($this->tab === 'generate') {
            $data['aiReady'] = FalClient::configured();
            $data['models'] = \App\Support\Admin\ModelCatalogue::studio('models');
            $look = $this->gen['look'] ? $c->looks->firstWhere('id', (int) $this->gen['look']) : null;
            $data['promptPreview'] = $generator->buildPrompt($c, $look, $this->gen['view'], $this->gen['notes']);
            $price = \App\Services\Generation\GenerationService::imageEstimate($this->gen['model'], count(array_filter((array) $this->gen['refs'])));
            $data['estimate'] = is_numeric($price) ? (float) $price * max(1, (int) $this->gen['variations']) : null;
            $data['generations'] = $c->generations()->limit(20)->get();
            $data['running'] = $data['generations']->contains(fn (AiGeneration $g) => $g->isRunning());
        }
        if ($this->tab === 'approve') {
            $data['default'] = $c->defaultLook();
        }

        return view('livewire.characters.show', $data);
    }
}
