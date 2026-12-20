<?php

namespace App\Livewire\Dialogue;

use App\Models\Activity;
use App\Models\AssetVersion;
use App\Models\Character;
use App\Models\DialogueSetup;
use App\Models\Project;
use App\Models\Shot;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * I11 Multi-speaker dialogue & targeted lip sync for one shot (opened from Director Vision, Dialogue & Performance,
 * Final Video and Review — not a sidebar route). Lines are imported from the shot's dialogue tracks (the project's
 * production data); edits here are shot-only overrides. Max 5 speakers, shot ≤ 30 s. Identity anchors are manual.
 * Setup is free. Execution is a quoted, confirmed Kling LipSync request per approved dialogue line (one speaker each),
 * which arrives as a new pending video version; the source take is never changed.
 */
#[Layout('layouts.app')]
#[Title('Multi-speaker dialogue & lip sync')]
class Studio extends Component
{
    public Project $project;

    public Shot $shot;

    public ?int $source = null;

    public array $order = [];

    public array $overrides = [];

    public array $use = [];

    public array $anchors = [];

    public bool $hideTags = false;

    public bool $reuse = false;

    public string $notes = '';

    public string $target = '';

    public string $anchorTime = '0';

    public string $notice = '';

    public bool $quoting = false;

    public ?int $lineId = null;

    public string $lipModel = '';

    public function mount(Project $project, Shot $shot): void
    {
        abort_unless($shot->project_id === $project->id, 404);
        $this->authorize('view', $project);
        $s = DialogueSetup::firstWhere('shot_id', $shot->id);
        $this->source = $s?->source_asset_version_id;
        $this->order = $s?->speaker_order ?? [];
        $this->overrides = $s?->overrides ?? [];
        $this->use = $s?->use ?? [];
        $this->anchors = $s?->anchors ?? [];
        $this->hideTags = (bool) $s?->hide_tags;
        $this->reuse = (bool) $s?->reuse_rejected;
        $this->notes = (string) $s?->notes;
        $this->syncOrder();
        if (! $this->source && ($v = $shot->videoAsset?->currentVersion)) {
            $this->source = $v->id;
        }
    }

    /** Speaker identity key = character id when known, else the screenplay label (prototype fallback). */
    private function key($t): string
    {
        return $t->character_id ? 'c'.$t->character_id : 'n'.Str::upper(trim((string) $t->character_name));
    }

    private function tracks()
    {
        return $this->shot->audioTracks()->orderBy('position')->orderBy('id')->get()->filter(fn ($t) => trim((string) $t->text) !== '' || $t->asset_id)->values();
    }

    private function speakers(): array
    {
        return $this->tracks()->mapWithKeys(fn ($t) => [$this->key($t) => Str::title(mb_strtolower((string) $t->character_name)) ?: 'Speaker'])->all();
    }

    private function syncOrder(): void
    {
        $names = array_keys($this->speakers());
        $this->order = array_values(array_filter($this->order, fn ($n) => in_array($n, $names, true)));
        foreach ($names as $n) {
            if (! in_array($n, $this->order, true)) {
                $this->order[] = $n;
            }
        }
    }

    /** Effective lines: dialogue track defaults + shot-only overrides. Timing is already shot-relative (track offset). */
    private function lines(): array
    {
        $chars = Character::where('project_id', $this->project->id)->get()->keyBy('id');
        $elapsed = 0.0;

        return $this->tracks()->map(function ($t) use ($chars, &$elapsed) {
            $o = $this->overrides[$t->id] ?? [];
            $text = (string) ($o['text'] ?? $t->text ?? '');
            $words = max(1, str_word_count($text));
            $defDur = round(min(10, $words / 2.6 + 0.4), 1);
            $voice = $t->asset_id ? 'Dialogue audio #'.$t->asset_id.' ('.($t->asset?->status ?? 'missing').')'
                : (($v = $chars[$t->character_id]?->voice ?? null) ? 'Character voice · '.($v['voice_id'] ?? 'custom') : '');
            $start = (float) ($o['start'] ?? ($t->offset_seconds ?? $elapsed));
            $dur = (float) ($o['duration'] ?? $defDur);
            $elapsed = $start + $dur;

            return ['id' => $t->id, 'speaker' => $this->key($t), 'label' => Str::title(mb_strtolower((string) $t->character_name)), 'text' => $text,
                'voice' => (string) ($o['voice'] ?? $voice), 'start' => $start, 'duration' => $dur, 'enabled' => ($this->use[$t->id] ?? true) !== false,
                'override' => $o !== [], 'approvedAudio' => $t->asset?->status === 'approved'];
        })->all();
    }

    private function candidates()
    {
        // Every version of the shot's video take (approved, pending or rejected).
        $ids = array_filter([$this->shot->video_asset_id]);

        return AssetVersion::whereIn('asset_id', $ids)->with('asset')->orderByDesc('version')->get();
    }

    private function sourceVersion(): ?AssetVersion
    {
        return $this->source ? $this->candidates()->firstWhere('id', $this->source) : null;
    }

    public function issues(): array
    {
        $out = [];
        $names = $this->speakers();
        $dur = (float) $this->shot->duration_seconds;
        $lines = collect($this->lines())->where('enabled', true);
        $src = $this->sourceVersion();
        if (! $names) {
            $out[] = 'Add and assign dialogue to this shot in Dialogue & Performance first.';
        }
        if (count($names) > 5) {
            $out[] = 'Maximum five speakers per shot; revise the shot.';
        }
        if ($lines->isEmpty()) {
            $out[] = 'Select at least one dialogue line.';
        }
        if (! ($dur > 0 && $dur <= 30)) {
            $out[] = 'Shot duration must be greater than zero and no more than 30 seconds.';
        }
        if (! $src) {
            $out[] = 'Select a source video take.';
        } elseif ($src->asset?->status === 'rejected' && ! $this->reuse) {
            $out[] = 'Confirm reuse of the rejected source video.';
        }
        foreach ($lines as $l) {
            if (trim($l['text']) === '' || trim($l['voice']) === '' || $l['start'] < 0 || $l['duration'] <= 0 || $l['start'] + $l['duration'] > $dur + 1e-6) {
                $out[] = 'Check text, voice and timing for '.$l['label'].' / line '.$l['id'].'.';
            }
            if (empty($this->anchors[$l['speaker']])) {
                $out[] = 'Place an identity anchor for '.$l['label'].'.';
            }
        }

        return array_values(array_unique($out));
    }

    public function move(string $n, int $offset): void
    {
        $i = array_search($n, $this->order, true);
        $j = $i === false ? -1 : $i + $offset;
        if ($i !== false && $j >= 0 && $j < count($this->order)) {
            [$this->order[$i], $this->order[$j]] = [$this->order[$j], $this->order[$i]];
            $this->persist();
        }
    }

    public function resetOrder(): void
    {
        $this->order = [];
        $this->syncOrder();
        $this->persist();
    }

    public function placeAnchor(float $x, float $y): void
    {
        $t = (float) $this->anchorTime;
        if ($this->target === '' || ! isset($this->speakers()[$this->target]) || $t < 0 || $t > (float) $this->shot->duration_seconds) {
            $this->notice = 'Choose a speaker card and a time within the shot first.';

            return;
        }
        $a = collect($this->anchors[$this->target] ?? [])->reject(fn ($p) => (float) $p['time'] === $t)
            ->push(['time' => round($t, 2), 'x' => round(max(0, min(1, $x)), 4), 'y' => round(max(0, min(1, $y)), 4)])->sortBy('time')->values()->all();
        $this->anchors[$this->target] = $a;
        $this->persist();
    }

    public function clearAnchors(string $n): void
    {
        unset($this->anchors[$n]);
        $this->persist();
    }

    public function setLine(int $id, string $key, $value): void
    {
        if (! $this->tracks()->contains('id', $id)) {
            return;
        }
        if ($key === 'enabled') {
            $this->use[$id] = (bool) $value;
        } elseif (in_array($key, ['text', 'voice'], true)) {
            $this->overrides[$id][$key] = mb_substr((string) $value, 0, $key === 'text' ? 2000 : 200);
        } elseif (in_array($key, ['start', 'duration'], true) && is_numeric($value)) {
            $this->overrides[$id][$key] = round(max(0, min(30, (float) $value)), 2);
        }
        $this->persist();
    }

    public function resetLine(int $id): void
    {
        unset($this->overrides[$id], $this->use[$id]);
        $this->persist();
    }

    public function updated($name): void
    {
        if (in_array($name, ['source', 'hideTags', 'reuse', 'notes'], true)) {
            if ($name === 'source') {
                $this->anchors = [];
                $this->reuse = false;
            }
            $this->persist();
        }
    }

    private function persist(): void
    {
        $this->authorize('update', $this->project);
        $this->validate(['notes' => 'nullable|string|max:3000']);
        DialogueSetup::updateOrCreate(['shot_id' => $this->shot->id], [
            'project_id' => $this->project->id, 'source_asset_version_id' => $this->sourceVersion()?->id, 'speaker_order' => $this->order,
            'overrides' => $this->overrides, 'use' => $this->use, 'anchors' => $this->anchors, 'hide_tags' => $this->hideTags,
            'reuse_rejected' => $this->reuse, 'notes' => $this->notes,
        ]);
        $this->quoting = false;
    }

    public function save(): void
    {
        $this->persist();
        Activity::log($this->project, 'dialogue.setup', 'I11 dialogue setup saved for '.$this->shot->code().' (free)');
        $this->notice = 'Setup saved. No charge.';
    }

    /** I12: per-line performance preset; the speaker's voice identity follows the character, not the screen position. */
    public function setLinePerformance(int $id, ?string $presetId, \App\Services\Voice\VoiceStudio $vs): void
    {
        $this->authorize('update', $this->project);
        $track = $this->shot->audioTracks()->with('character')->findOrFail($id);
        try {
            $perf = $vs->setTrackPerformance($track, $presetId ? (int) $presetId : null, auth()->user());
        } catch (\RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->notice = $perf ? "Line {$id}: “{$perf->name}” delivery." : "Line {$id}: character default delivery.";
    }

    /** Paid (confirmed in the browser with the quotation): text-to-speech for ONE speaker's line → new audio version. */
    public function generateLine(int $id, \App\Services\Ai\VoiceGenerator $g): void
    {
        $this->authorize('update', $this->project);
        $track = $this->shot->audioTracks()->findOrFail($id);
        try {
            $g->start($track, auth()->user());
        } catch (\RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->notice = "Dialogue audio requested for {$track->character_name}. Review and approve it here when it arrives.";
    }

    public function reviewLine(int $id, string $status, \App\Services\Generation\GenerationService $s): void
    {
        $this->authorize('update', $this->project);
        abort_unless(in_array($status, ['approved', 'rejected'], true), 422);
        $track = $this->shot->audioTracks()->findOrFail($id);
        abort_unless($track->asset, 404);
        $s->review($track->asset, $status);
        $this->notice = "{$track->character_name} line audio is now ".(\App\Models\Asset::STATUSES[$status] ?? $status).'.';
    }

    /** Paid: one approved line → Kling LipSync → new pending take. Runs only from the confirmed quotation. */
    public function confirmLipSync(\App\Services\Ai\V140Generator $g): void
    {
        $this->authorize('update', $this->project);
        if ($this->issues()) {
            $this->notice = 'Resolve the readiness issues first.';

            return;
        }
        $line = $this->tracks()->firstWhere('id', $this->lineId);
        if (! $line || ! $this->sourceVersion()) {
            $this->notice = 'Choose the line to lip-sync.';

            return;
        }
        $this->persist();
        try {
            $g->startLipSync($this->shot, $this->sourceVersion(), $line, auth()->user(), $this->lipModel ?: (string) array_key_first(\App\Services\Generation\GenerationService::models('lipsync_models')), $this->snapshot());
        } catch (\RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->quoting = false;
        $this->notice = 'Lip sync requested. The result arrives as a new pending take of this shot — the source take is unchanged.';
    }

    public function snapshot(): array
    {
        return ['schema' => 'cgstudio.i11.v1', 'project' => $this->project->id, 'shot' => $this->shot->id, 'sourceVersionId' => $this->sourceVersion()?->id,
            'lines' => collect($this->lines())->map(fn ($l) => $l + ['lineVersion' => substr(md5($l['text'].'|'.$l['voice']), 0, 10)])->all(),
            'speakerOrder' => $this->order, 'identityAnchors' => $this->anchors, 'notes' => $this->notes, 'hideTags' => true,
            'reuseRejected' => $this->reuse, 'trackingMode' => 'manual identity anchors; live tracking not connected', 'duration' => (float) $this->shot->duration_seconds];
    }

    public function render()
    {
        $this->syncOrder();

        return view('livewire.dialogue.studio', [
            'speakers' => $this->speakers(), 'lines' => $this->lines(), 'candidates' => $this->candidates(), 'src' => $this->sourceVersion(),
            'issues' => $this->issues(), 'snapshot' => $this->snapshot(),
            'lipModels' => $lm = \App\Services\Generation\GenerationService::models('lipsync_models'),
            'lipEstimate' => \App\Services\Generation\GenerationService::estimate($lm[$this->lipModel] ?? reset($lm) ?: null, (float) $this->shot->duration_seconds),
            'speakerVoices' => \App\Models\Character::where('project_id', $this->project->id)->get()->mapWithKeys(fn ($c) => ['c'.$c->id => $c->default_voice_preset_id ? ($c->voice['label'] ?? 'Character voice preset') : null])->filter()->all(),
            'trackModels' => $this->tracks()->keyBy('id'),
            'perfPresets' => \App\Services\Voice\VoiceStudio::enabled() ? \App\Models\LibraryPreset::visibleTo(auth()->id())->where('category', \App\Services\Voice\VoiceStudio::PRESET_CATEGORY)->where('field', 'voice|performance')->orderByRaw('user_id is not null')->orderBy('id')->get() : collect(),
            'syncable' => $this->tracks()->filter(fn ($t) => $t->asset?->status === 'approved' && ($this->use[$t->id] ?? true) !== false)->values(),
        ]);
    }
}
