<?php

namespace App\Livewire\Voice;

use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\Character;
use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\ShotAudioTrack;
use App\Models\VoiceAuthorization;
use App\Models\VoiceProfile;
use App\Models\VoiceSample;
use App\Services\Ai\VoiceStudioGenerator;
use App\Services\Voice\VoiceStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * V1.40.1 I12 — Character Voice Studio: 12-step guided voice preparation, cloning / training, testing,
 * approval and Character Voice Presets. Preparation is free; every paid step is quoted and confirmed.
 */
#[Layout('layouts.app')]
#[Title('Character Voice Studio')]
class Studio extends Component
{
    use WithFileUploads;

    public Project $project;

    public ?VoiceProfile $profile = null;

    #[Url]
    public int $step = 1;

    public array $identity = ['name' => '', 'character_id' => '', 'description' => '', 'primary_language' => 'en', 'secondary_languages' => [], 'accent' => '', 'characteristics' => ''];

    public array $auth = ['speaker_name' => '', 'relationship' => 'self', 'consent_statement' => '', 'project_usage' => true, 'commercial_usage' => false,
        'cross_project_usage' => false, 'sharing_permission' => false, 'expires_at' => '', 'confirm' => false];

    public string $revokeReason = '';

    public string $scriptLang = 'en';

    public string $customLine = '';

    public $recOriginal;

    public $recProcessed;

    public array $test = ['text' => '', 'language' => 'en', 'emotion' => 'neutral', 'speed' => 1, 'pitch' => 0];

    public array $assessment = [];

    public array $reasons = [];

    public string $reviewNotes = '';

    public array $presetForm = ['name' => '', 'description' => '', 'emotion' => 'neutral', 'speed' => 1, 'pitch' => 0, 'intensity' => 1, 'pronunciation' => '', 'character_id' => ''];

    public array $perfForm = ['name' => '', 'emotion' => 'neutral', 'speed' => 1, 'pitch' => 0, 'intensity' => 1, 'guidance' => ''];

    public array $combine = ['identity' => '', 'performance' => ''];

    public ?string $stsAsset = null;

    public string $stsModel = 'fal-ai/chatterbox/speech-to-speech';

    public string $quoting = '';

    public string $notice = '';

    public const CHECKLIST = ['quiet' => 'Quiet recording environment', 'music' => 'No background music', 'tv' => 'No television or background conversations',
        'mic' => 'Suitable microphone', 'distance' => 'Consistent microphone distance (about 15–20 cm)', 'echo' => 'Minimal echo (soft furnishings, closed room)',
        'clip' => 'No audio clipping (meter stays out of the red)', 'one' => 'One speaker at a time', 'clear' => 'Clear and natural pronunciation', 'fx' => 'No audio effects or filters'];

    public const ASSESSMENT = ['similarity' => 'Voice similarity', 'naturalness' => 'Naturalness', 'clarity' => 'Speech clarity', 'pronunciation' => 'Pronunciation',
        'accent' => 'Accent consistency', 'emotion' => 'Emotional accuracy', 'suitability' => 'Character suitability'];

    public const REJECT_REASONS = ['Incorrect pronunciation', 'Incorrect accent', 'Insufficient voice similarity', 'Unnatural delivery', 'Poor emotional performance',
        'Audio artifacts', 'Inconsistent voice identity', 'Other'];

    public const ACTIONS = ['Incorrect pronunciation' => 'Add pronunciation settings or recordings of the problem words.', 'Incorrect accent' => 'Add more recordings in the target accent.',
        'Insufficient voice similarity' => 'Add more accepted recordings, then request a new clone.', 'Unnatural delivery' => 'Change supported voice settings (speed, emotion).',
        'Poor emotional performance' => 'Use a performance preset or record the emotional categories.', 'Audio artifacts' => 'Replace noisy or clipped recordings.',
        'Inconsistent voice identity' => 'Remove recordings with a different microphone or room, then retrain.', 'Other' => 'Change the compatible model or request retraining.'];

    public function mount(Project $project, ?VoiceProfile $profile = null): void
    {
        abort_unless(VoiceStudio::enabled(), 404);
        $this->authorize('view', $project);
        $this->project = $project;
        if (! LibraryPreset::whereNull('user_id')->where('category', VoiceStudio::PRESET_CATEGORY)->exists()) {
            VoiceStudio::seedPerformancePresets(); // standard, free performance presets (idempotent)
        }
        if ($profile?->exists) {
            abort_unless($profile->project_id === $project->id && $profile->user_id === auth()->id(), 404);
            $this->profile = $profile;
            $this->fillFromProfile();
        } else {
            $this->step = 1;
            $this->identity['character_id'] = (string) request('character', '');
        }
    }

    private function fillFromProfile(): void
    {
        $p = $this->profile;
        $this->identity = ['name' => $p->name, 'character_id' => (string) $p->character_id, 'description' => (string) $p->description, 'primary_language' => $p->primary_language,
            'secondary_languages' => $p->secondary_languages ?? [], 'accent' => (string) $p->accent, 'characteristics' => implode(', ', $p->characteristics ?? [])];
        if ($a = $p->authorization()) {
            $this->auth = ['speaker_name' => $a->speaker_name, 'relationship' => $a->relationship, 'consent_statement' => $a->consent_statement, 'project_usage' => $a->project_usage,
                'commercial_usage' => $a->commercial_usage, 'cross_project_usage' => $a->cross_project_usage, 'sharing_permission' => $a->sharing_permission,
                'expires_at' => $a->expires_at?->toDateString() ?? '', 'confirm' => true];
        }
        $this->scriptLang = $p->primary_language;
        $this->test['language'] = $p->primary_language;
        $this->assessment = $p->review['assessment'] ?? [];
        $this->presetForm['name'] = $p->name.' — Original Voice';
        $this->presetForm['description'] = (string) $p->description;
        $this->presetForm['character_id'] = (string) $p->character_id;
        $this->step = max(1, min(12, request()->has('step') ? $this->step : $p->step));
    }

    private function editable(): VoiceProfile
    {
        $this->authorize('update', $this->project);
        abort_unless($this->profile && $this->profile->user_id === auth()->id(), 403);

        return $this->profile;
    }

    /* ------------------------------------------------------------------ navigation */

    public function go(int $step): void
    {
        if (! $this->profile && $step > 1) {
            $this->notice = 'Save the voice identity first.';

            return;
        }
        $this->step = max(1, min(12, $step));
        $this->profile?->update(['step' => max($this->profile->step, $this->step)]);
        $this->quoting = '';
    }

    public function next(): void
    {
        if ($this->step === 1) {
            $this->saveIdentity();
            if (! $this->profile || $this->getErrorBag()->isNotEmpty()) {
                return;
            }
        }
        $this->go($this->step + 1);
    }

    public function back(): void
    {
        $this->go($this->step - 1);
    }

    public function saveDraft(): void
    {
        if ($this->step === 1) {
            $this->saveIdentity();
        }
        $this->profile?->update(['step' => max($this->profile->step, $this->step)]);
        $this->notice = 'Draft saved. Resume any time from Character Voice Studio. No charge.';
    }

    /* ------------------------------------------------------------------ step 01 */

    public function saveIdentity(): void
    {
        $this->authorize('update', $this->project);
        $this->validate([
            'identity.name' => 'required|string|max:120', 'identity.description' => 'nullable|string|max:2000',
            'identity.primary_language' => 'required|in:'.implode(',', array_keys(VoiceProfile::LANGUAGES)),
            'identity.secondary_languages' => 'array', 'identity.secondary_languages.*' => 'in:'.implode(',', array_keys(VoiceProfile::LANGUAGES)),
            'identity.accent' => 'nullable|string|max:120', 'identity.characteristics' => 'nullable|string|max:300',
            'identity.character_id' => 'nullable',
        ]);
        $char = $this->identity['character_id'] !== '' ? $this->project->characters()->find($this->identity['character_id']) : null;
        $data = ['name' => $this->identity['name'], 'character_id' => $char?->id, 'description' => $this->identity['description'] ?: null,
            'primary_language' => $this->identity['primary_language'], 'secondary_languages' => array_values(array_diff($this->identity['secondary_languages'], [$this->identity['primary_language']])),
            'accent' => $this->identity['accent'] ?: null, 'characteristics' => array_values(array_filter(array_map('trim', explode(',', $this->identity['characteristics']))))];
        if ($this->profile) {
            $this->editable()->update($data);
        } else {
            $this->profile = VoiceProfile::create($data + ['user_id' => auth()->id(), 'project_id' => $this->project->id, 'status' => 'draft', 'step' => 1]);
            Activity::log($this->project, 'voice.profile', "Voice profile {$this->profile->name} created (free)");
        }
        $this->scriptLang = $this->profile->primary_language;
        $this->notice = 'Voice identity saved.';
    }

    public function saveAuthorization(): void
    {
        $p = $this->editable();
        $this->validate(['auth.speaker_name' => 'required|string|max:120', 'auth.relationship' => 'required|in:'.implode(',', array_keys(VoiceAuthorization::RELATIONSHIPS)),
            'auth.consent_statement' => 'required|string|min:20|max:3000', 'auth.expires_at' => 'nullable|date|after:today', 'auth.confirm' => 'accepted']);
        $a = $p->authorizations()->create(['speaker_name' => $this->auth['speaker_name'], 'relationship' => $this->auth['relationship'], 'consent_statement' => $this->auth['consent_statement'],
            'project_usage' => (bool) $this->auth['project_usage'], 'commercial_usage' => (bool) $this->auth['commercial_usage'], 'cross_project_usage' => (bool) $this->auth['cross_project_usage'],
            'sharing_permission' => (bool) $this->auth['sharing_permission'], 'expires_at' => $this->auth['expires_at'] ?: null, 'recorded_by' => auth()->id()]);
        $a->audit('recorded', auth()->user(), 'Scope: '.implode(', ', array_keys(array_filter(['project' => $a->project_usage, 'commercial' => $a->commercial_usage, 'cross-project' => $a->cross_project_usage, 'sharing' => $a->sharing_permission]))));
        Activity::log($this->project, 'voice.authorization', "Speaker authorization recorded for voice {$p->name}");
        $this->notice = 'Speaker authorization recorded.';
    }

    public function revokeAuthorization(): void
    {
        $p = $this->editable();
        $a = $p->authorization();
        if (! $a || $a->revoked_at) {
            return;
        }
        $this->validate(['revokeReason' => 'required|string|min:5|max:500']);
        $a->update(['revoked_at' => now(), 'revoked_reason' => $this->revokeReason]);
        $a->audit('revoked', auth()->user(), $this->revokeReason);
        Activity::log($this->project, 'voice.authorization', "Speaker authorization revoked for voice {$p->name}: {$this->revokeReason}");
        $this->revokeReason = '';
        $this->notice = 'Authorization revoked. New generation with this voice is blocked; existing approved audio and history are kept.';
    }

    /* ------------------------------------------------------------------ steps 02–04 */

    public function chooseMethod(string $method, string $provider): void
    {
        $p = $this->editable();
        $prov = VoiceStudio::provider($provider);
        abort_unless($prov && $prov['method'] === $method, 422);
        if (in_array($p->status, ['queued', 'preparing', 'cloning', 'training', 'processing'], true)) {
            $this->notice = 'A provider operation is running for this voice.';

            return;
        }
        $p->update(['method' => $method, 'provider_model' => $provider]);
        $this->notice = $prov['label'].' selected.';
    }

    public function toggleCheck(string $key): void
    {
        $p = $this->editable();
        abort_unless(isset(self::CHECKLIST[$key]), 422);
        $c = $p->checklist ?? [];
        $c[$key] = ! ($c[$key] ?? false);
        $p->update(['checklist' => $c]);
    }

    public function toggleLine(string $key): void
    {
        $p = $this->editable();
        $s = $p->script ?? ['lines' => [], 'custom' => []];
        $s['lines'] = in_array($key, $s['lines'] ?? [], true) ? array_values(array_diff($s['lines'], [$key])) : array_merge($s['lines'] ?? [], [$key]);
        $p->update(['script' => $s]);
    }

    public function selectCategory(string $cat): void
    {
        $p = $this->editable();
        $lines = VoiceStudio::scripts()['languages'][$this->scriptLang]['lines'][$cat] ?? [];
        $s = $p->script ?? ['lines' => [], 'custom' => []];
        foreach (array_keys($lines) as $i) {
            $s['lines'][] = "{$this->scriptLang}|{$cat}|{$i}";
        }
        $s['lines'] = array_values(array_unique($s['lines']));
        $p->update(['script' => $s]);
    }

    public function addCustom(): void
    {
        $p = $this->editable();
        $this->validate(['customLine' => 'required|string|max:500']);
        $s = $p->script ?? ['lines' => [], 'custom' => []];
        $s['custom'][] = $this->customLine;
        $p->update(['script' => $s]);
        $this->customLine = '';
    }

    public function removeCustom(int $i): void
    {
        $p = $this->editable();
        $s = $p->script ?? ['lines' => [], 'custom' => []];
        array_splice($s['custom'], $i, 1);
        $p->update(['script' => $s]);
    }

    /** Import screenplay dialogue (free): the character's lines, or every line in the project. */
    public function importScreenplay(): void
    {
        $p = $this->editable();
        $s = $p->script ?? ['lines' => [], 'custom' => []];
        $lines = $this->screenplayLines()->take(40);
        $s['custom'] = array_values(array_unique(array_merge($s['custom'] ?? [], $lines->all())));
        $p->update(['script' => $s]);
        $this->notice = $lines->count().' screenplay line(s) imported.';
    }

    private function screenplayLines()
    {
        return ShotAudioTrack::where('project_id', $this->project->id)->when($this->profile?->character_id, fn ($q) => $q->where('character_id', $this->profile->character_id))
            ->whereNotNull('text')->pluck('text')->map(fn ($t) => trim($t))->filter()->unique()->values();
    }

    /* ------------------------------------------------------------------ steps 05–06 */

    public function saveRecording(array $meta, VoiceStudio $vs): void
    {
        $p = $this->editable();
        $this->validate(['recOriginal' => 'required|file|max:131072', 'recProcessed' => 'nullable|file|max:131072']);
        try {
            $session = (int) $p->samples()->max('session') ?: 1;
            $vs->addSample($p, $this->recOriginal, $this->recProcessed, $meta + ['session' => $session], auth()->user());
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        } finally {
            $this->reset('recOriginal', 'recProcessed');
        }
        $this->notice = 'Recording saved (original kept, prepared copy stored separately).';
    }

    private function sample(int $id): VoiceSample
    {
        return $this->editable()->samples()->findOrFail($id);
    }

    public function setSample(int $id, string $field, $value, VoiceStudio $vs): void
    {
        $s = $this->sample($id);
        match ($field) {
            'name' => $s->update(['name' => mb_substr(trim((string) $value), 0, 120) ?: $s->name]),
            'category' => array_key_exists($value, VoiceStudio::scripts()['emotions']) ? $s->update(['category' => $value]) : null,
            'transcript' => $s->update(['transcript' => mb_substr((string) $value, 0, 2000)]),
            'language' => array_key_exists($value, VoiceProfile::LANGUAGES) ? $s->update(['language' => $value]) : null,
            default => null,
        };
    }

    /** Manual checks that cannot be detected locally (single speaker, music). */
    public function setCheck(int $id, string $check, bool $value, VoiceStudio $vs): void
    {
        $s = $this->sample($id);
        abort_unless(in_array($check, ['confirmed', 'multiple_speakers', 'music'], true), 422);
        $c = $s->checks ?? [];
        $c[$check] = $value;
        $s->update(['checks' => $c]);
        $vs->classify($s);
    }

    public function deleteSample(int $id): void
    {
        $s = $this->sample($id);
        $s->delete(); // the stored assets stay in the project library (storage and retention rules apply)
        $this->notice = 'Recording removed from this voice. The audio files stay in the project library.';
    }

    /* ------------------------------------------------------------------ steps 08–09 */

    public function openQuote(string $what): void
    {
        $this->quoting = $what;
    }

    public function confirmClone(VoiceStudioGenerator $g): void
    {
        $p = $this->editable();
        try {
            $g->startClone($p, auth()->user());
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
            $this->quoting = '';

            return;
        }
        $this->quoting = '';
        $this->notice = 'Submitted to the generation queue. Status updates appear here; nothing is reported as finished until the provider returns a voice.';
    }

    public function cancelJob(): void
    {
        $p = $this->editable();
        $gen = $p->ai_generation_id ? AiGeneration::find($p->ai_generation_id) : null;
        if ($gen && $gen->status === 'queued') {
            $gen->update(['status' => 'cancelled']);
            $p->update(['status' => 'cancelled']);
            $this->notice = 'Cancelled before submission. No charge.';
        } else {
            $this->notice = 'The request is already with the provider and cannot be cancelled here.';
        }
    }

    /* ------------------------------------------------------------------ step 10 */

    public function useTestLine(string $text): void
    {
        $this->test['text'] = $text;
    }

    public function confirmTest(VoiceStudioGenerator $g): void
    {
        $p = $this->editable();
        try {
            $g->startTest($p, auth()->user(), (string) $this->test['text'], $this->test);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
            $this->quoting = '';

            return;
        }
        $this->quoting = '';
        $this->notice = 'Test sample requested. It appears in the comparison when the provider returns it.';
    }

    public function confirmSts(VoiceStudioGenerator $g): void
    {
        $p = $this->editable();
        $asset = $this->stsAsset ? Asset::where('project_id', $this->project->id)->where('type', 'audio')->find($this->stsAsset) : null;
        $sample = $asset ? VoiceSample::where('asset_id', $asset->id)->first() : null;
        $seconds = (float) ($sample?->duration ?: 30);
        if (! $asset) {
            $this->notice = 'Choose the recorded performance to convert.';

            return;
        }
        try {
            $g->startSts($p, auth()->user(), $asset, $seconds, $this->stsModel);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
            $this->quoting = '';

            return;
        }
        $this->quoting = '';
        $this->notice = 'Speech-to-speech conversion requested.';
    }

    /* ------------------------------------------------------------------ step 11 */

    private function decide(string $decision, string $status): void
    {
        $p = $this->editable();
        if (! $p->provider_voice_id || ! in_array($p->status, ['ready_for_testing', 'needs_improvement', 'approved', 'rejected'], true)) {
            $this->notice = 'There is no generated voice to review yet.';

            return;
        }
        $review = $p->review ?? [];
        $review['assessment'] = array_intersect_key($this->assessment, self::ASSESSMENT);
        $review['decision'] = $decision;
        $review['reasons'] = array_values(array_intersect($this->reasons, self::REJECT_REASONS));
        $review['actions'] = array_values(array_unique(array_map(fn ($r) => self::ACTIONS[$r], $review['reasons'])));
        $review['notes'] = mb_substr($this->reviewNotes, 0, 2000);
        $review['history'][] = ['decision' => $decision, 'by' => auth()->id(), 'at' => now()->toIso8601String(), 'voice_version' => $p->voice_version];
        $p->update(['review' => $review, 'status' => $status] + ($status === 'approved' ? ['approved_at' => now(), 'approved_by' => auth()->id()] : []));
        Activity::log($this->project, 'voice.review', "Voice {$p->name} v{$p->voice_version}: {$decision}");
    }

    public function approve(): void
    {
        $this->decide('approved', 'approved');
        if ($this->profile->status === 'approved') {
            $this->notice = 'Voice approved. Save it as a Character Voice Preset (free).';
            $this->go(12);
        }
    }

    public function needsImprovement(): void
    {
        $this->decide('needs_improvement', 'needs_improvement');
        $this->notice = 'Marked as needing improvement. Recordings and earlier versions are kept.';
    }

    public function reject(): void
    {
        if (! $this->reasons) {
            $this->notice = 'Choose at least one rejection reason.';

            return;
        }
        $this->decide('rejected', 'rejected');
        $this->notice = 'Voice rejected. Original recordings and approved versions are not deleted.';
    }

    /* ------------------------------------------------------------------ step 12 — presets */

    public function saveIdentityPreset(bool $asNewVersion, VoiceStudio $vs): void
    {
        $p = $this->editable();
        $this->validate(['presetForm.name' => 'required|string|max:120', 'presetForm.speed' => 'numeric|between:0.5,2', 'presetForm.pitch' => 'integer|between:-12,12',
            'presetForm.intensity' => 'numeric|between:0,2', 'presetForm.pronunciation' => 'nullable|string|max:1000']);
        try {
            $preset = $vs->saveIdentityPreset($p, auth()->user(), $this->presetForm + ['character_id' => $this->presetForm['character_id'] ?: null], $asNewVersion);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->combine['identity'] = (string) $preset->id;
        $this->notice = "Saved “{$preset->name}” in Character Voice Presets (private). No charge.";
    }

    public function savePerformancePreset(VoiceStudio $vs): void
    {
        $this->authorize('update', $this->project);
        $this->validate(['perfForm.name' => 'required|string|max:120', 'perfForm.speed' => 'numeric|between:0.5,2', 'perfForm.pitch' => 'integer|between:-12,12', 'perfForm.intensity' => 'numeric|between:0,2']);
        $preset = $vs->savePerformancePreset(auth()->user(), $this->perfForm['name'], $this->perfForm);
        $this->combine['performance'] = (string) $preset->id;
        $this->notice = "Performance preset “{$preset->name}” saved. It works with every compatible voice without retraining.";
    }

    public function saveCombined(VoiceStudio $vs): void
    {
        $this->authorize('update', $this->project);
        $id = LibraryPreset::where('user_id', auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->findOrFail($this->combine['identity']);
        $perf = LibraryPreset::visibleTo(auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->where('field', 'voice|performance')->findOrFail($this->combine['performance']);
        $preset = $vs->saveCombinedPreset(auth()->user(), $id, $perf);
        $this->notice = "Combined preset “{$preset->name}” saved. No retraining, no charge.";
    }

    public function duplicatePreset(int $id): void
    {
        $this->authorize('update', $this->project);
        $src = LibraryPreset::where('user_id', auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->findOrFail($id);
        $copy = $src->replicate();
        $copy->name = mb_substr($src->name.' (copy)', 0, 120);
        $copy->is_public = false;
        $copy->save();
        $this->notice = "Duplicated as “{$copy->name}”.";
    }

    public function archivePreset(int $id): void
    {
        $this->authorize('update', $this->project);
        $p = LibraryPreset::where('user_id', auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->findOrFail($id);
        $p->update(['meta' => array_merge($p->meta ?? [], ['archived' => ! ($p->meta['archived'] ?? false)])]);
    }

    public function associate(int $characterId, ?int $presetId, VoiceStudio $vs): void
    {
        $this->authorize('update', $this->project);
        $c = $this->project->characters()->findOrFail($characterId);
        $preset = $presetId ? LibraryPreset::where('user_id', auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->whereIn('field', ['voice|identity', 'voice|combined'])->findOrFail($presetId) : null;
        try {
            $vs->associate($c, $preset, auth()->user());
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->notice = $preset ? "{$c->name} now uses “{$preset->name}” for screenplay dialogue." : "{$c->name} has no default character voice preset.";
    }

    /* ------------------------------------------------------------------ render */

    public function render(VoiceStudio $vs)
    {
        $p = $this->profile?->fresh();
        $p?->syncStatus();
        $this->profile = $p;
        $prov = $p ? VoiceStudio::provider($p->provider_model) : null;
        $samples = $p ? $p->samples()->with(['asset.currentVersion', 'processed.currentVersion'])->orderBy('id')->get() : collect();
        $myPresets = LibraryPreset::where('user_id', auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->latest('id')->get();
        $perfPresets = LibraryPreset::visibleTo(auth()->id())->where('category', VoiceStudio::PRESET_CATEGORY)->where('field', 'voice|performance')->orderByRaw('user_id is not null')->orderBy('id')->get();
        $gens = $p ? AiGeneration::where('subject_type', VoiceProfile::class)->where('subject_id', $p->id)->latest('id')->take(10)->get() : collect();
        $review = $p?->review ?? [];
        $assetIds = collect($review['tests'] ?? [])->pluck('asset_id')->merge(collect($review['conversions'] ?? [])->pluck('asset_id'))->push($p?->preview_asset_id)->filter();

        return view('livewire.voice.studio', [
            'profiles' => VoiceProfile::where('project_id', $this->project->id)->where('user_id', auth()->id())->whereNull('archived_at')->latest('updated_at')->get(),
            'characters' => $this->project->characters()->orderBy('position')->get(),
            'providers' => VoiceStudio::providers(), 'prov' => $prov, 'samples' => $samples,
            'coverage' => $p ? $vs->coverage($p) : null, 'scripts' => VoiceStudio::scripts(),
            'quickLoad' => Asset::where('project_id', $this->project->id)->where('type', 'audio')->where(fn ($q) => $q->whereNull('context')->orWhere('context', '!=', 'voice_training'))
                ->with('currentVersion')->latest('id')->take(30)->get(),
            'screenplay' => $p ? $this->screenplayLines()->take(20) : collect(),
            'gens' => $gens, 'generated' => Asset::whereIn('id', $assetIds)->with('currentVersion')->get()->keyBy('id'),
            'cloneQuote' => $prov ? VoiceStudioGenerator::cloneQuote($prov) : null, 'testQuote' => VoiceStudioGenerator::testQuote((string) $this->test['text'] ?: 'x'),
            'myPresets' => $myPresets, 'perfPresets' => $perfPresets, 'stsModels' => config('cgstudio.voice_studio.sts_models'),
            'authz' => $p?->authorization(), 'authProblem' => $p ? $vs->authorizationProblem($p, 'train') : null,
        ]);
    }
}
