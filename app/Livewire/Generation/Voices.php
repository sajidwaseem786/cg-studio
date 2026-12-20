<?php

namespace App\Livewire\Generation;

use App\Models\Project;
use App\Services\Generation\GenerationService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/** Audio & Voice Assignment: a default voice per character, used by every shot unless overridden. */
#[Layout('layouts.app')]
#[Title('Dialogue & Performance')]
class Voices extends Component
{
    public Project $project;

    public array $voices = [];

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $first = \App\Models\AiModelPreset::pick('voice', GenerationService::models('voice_models'));
        foreach ($project->characters()->get() as $c) {
            $this->voices[$c->id] = ($c->voice ?? []) + ['model' => $first, 'voice_id' => '', 'speed' => 1, 'pitch' => 0, 'emotion' => ''];
        }
    }

    public function save(int $id, GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $c = $this->project->characters()->findOrFail($id);
        try {
            $s->setCharacterVoice($c, $this->voices[$id] ?? null);
        } catch (RuntimeException $e) {
            $this->addError("voice_{$id}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->notice = "{$c->name}’s voice saved. Shots use it unless a track chooses another voice.";
    }

    public function clear(int $id, GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        $c = $this->project->characters()->findOrFail($id);
        $s->setCharacterVoice($c, null);
        $this->voices[$id]['voice_id'] = '';
        $this->notice = "{$c->name} has no default voice now.";
    }

    /** I12: optional default Character Voice Preset (characters without one keep their existing voice workflow). */
    public function applyPreset(int $id, ?string $presetId, \App\Services\Voice\VoiceStudio $vs): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        $c = $this->project->characters()->findOrFail($id);
        $preset = $presetId ? \App\Models\LibraryPreset::where('user_id', auth()->id())->where('category', $vs::PRESET_CATEGORY)->whereIn('field', ['voice|identity', 'voice|combined'])->find($presetId) : null;
        try {
            $vs->associate($c, $preset, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError("voice_{$id}", \App\Support\ProviderText::neutral($e->getMessage()));

            return;
        }
        $this->voices[$id] = ($c->fresh()->voice ?? []) + ['model' => array_key_first(GenerationService::models('voice_models')), 'voice_id' => '', 'speed' => 1, 'pitch' => 0, 'emotion' => ''];
        $this->notice = $preset ? "{$c->name} now uses “{$preset->name}”. Screenplay dialogue retrieves it automatically." : "{$c->name}’s character voice preset was removed; the current voice stays until you change it.";
    }

    public function render()
    {
        $characters = $this->project->characters()->with(['references.asset.currentVersion', 'looks'])->orderBy('position')->get();

        return view('livewire.generation.voices', [
            'characters' => $characters,
            'models' => GenerationService::models('voice_models'),
            'voicePresets' => \App\Services\Voice\VoiceStudio::enabled() ? \App\Models\LibraryPreset::where('user_id', auth()->id())->where('category', \App\Services\Voice\VoiceStudio::PRESET_CATEGORY)
                ->whereIn('field', ['voice|identity', 'voice|combined'])->latest('id')->get()->reject(fn ($x) => $x->meta['archived'] ?? false) : null,
            'trackCounts' => \App\Models\ShotAudioTrack::where('project_id', $this->project->id)->selectRaw('character_id, count(*) n')->groupBy('character_id')->pluck('n', 'character_id'),
        ]);
    }
}
