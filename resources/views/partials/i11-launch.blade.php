{{-- I11 entry point (Director Vision, Dialogue & Performance, Final Video, Review). Needs $project, $shot. --}}
<div class="i140" style="margin:0 0 12px"><div class="irow"><div style="flex:1"><b>I11 · Multi-speaker dialogue &amp; lip sync</b><p style="margin:2px 0 0">Up to five speakers · Import screenplay lines · Assign identity and timing.</p></div>
    <a class="btn" href="{{ route('dialogue.studio', [$project, $shot]) }}" wire:navigate>Open dialogue studio</a></div>
@if (\App\Services\Voice\VoiceStudio::enabled())
    {{-- I12 (minimal): character voices are retrieved automatically from each speaker's character voice preset. --}}
    @php($i12 = $shot->audioTracks()->with('character', 'asset')->get()->filter(fn ($t) => trim((string) $t->text) !== '' || $t->asset_id))
    @if ($i12->isNotEmpty())
        <div class="irow" style="margin-top:6px"><small style="flex:1">♪ @foreach ($i12->unique('character_name') as $t){{ \Illuminate\Support\Str::title(mb_strtolower((string) $t->character_name)) }}: {{ $t->effectiveVoice()['label'] ?? ($t->effectiveVoice() ? str_replace('_', ' ', $t->effectiveVoice()['voice_id']) : 'no voice yet') }}@if (! $loop->last) · @endif @endforeach</small>
            <a class="btn" href="{{ route('generation.shot', [$project, $shot, 'tab' => 'audio']) }}" wire:navigate>Text-to-speech &amp; performance presets</a>
            <a class="btn" href="{{ route('voice.studio', $project) }}" wire:navigate>Speech-to-speech &amp; voices</a></div>
    @endif
@endif
</div>
