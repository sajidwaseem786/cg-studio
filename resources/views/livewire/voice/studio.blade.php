{{-- V1.40.1 I12 · Character Voice Studio. Reuses w29 / cg35 / cg25 prototype markup; no new visual language. --}}
<div>
    <x-pagehead title="Character Voice Studio" lead="Prepare, clone or train, test and approve reusable character voices from authorized recordings." eyebrow="CG STUDIO / V1.40.1 · I12" badge="Voice preparation" :project="$project" />
    <aside class="cg25-pageguide" aria-label="How it works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>Twelve guided steps. Recording, uploading, checking and preparing audio are free and done in your browser. Cloning, training, voice tests and speech-to-speech are paid fal.ai or provider operations: each one shows an itemized quotation and runs only after you confirm it. Originals are never modified, and nothing is approved automatically.</p></div></aside>
    @if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif

    <div class="w29">
        <section class="panel">
            <div class="bar"><span class="kicker grow">Voice profiles</span>
                <a class="wbtn" href="{{ route('voice.studio', $project) }}" wire:navigate>＋ New voice</a>
                <a class="wbtn" href="{{ route('presets.index', ['category' => 'character_voice']) }}" wire:navigate>Character Voice Presets</a>
                <a class="wbtn" href="{{ route('generation.voices', $project) }}" wire:navigate>Dialogue &amp; Performance</a></div>
            <div class="bar">
                @forelse ($profiles as $x)
                    <a class="wbtn {{ $profile?->id === $x->id ? 'primary' : '' }}" href="{{ route('voice.studio', [$project, $x]) }}" wire:navigate>{{ $x->name }} · {{ \App\Models\VoiceProfile::STATUSES[$x->status] ?? $x->status }}</a>
                @empty
                    <small class="muted">No voice profiles in this project yet. Start with Step 01.</small>
                @endforelse
            </div>
        </section>

        <section class="panel">
            <div class="steps" role="tablist" aria-label="Voice preparation steps">
                @foreach (\App\Models\VoiceProfile::STEPS as $n => $label)
                    <button type="button" role="tab" aria-selected="{{ $step === $n ? 'true' : 'false' }}" class="{{ $step === $n ? 'active' : '' }}" wire:click="go({{ $n }})" @disabled(! $profile && $n > 1)>{{ str_pad($n, 2, '0', STR_PAD_LEFT) }} · {{ $label }}</button>
                @endforeach
            </div>
            @if ($profile)
                <div class="bar" style="margin-top:8px"><span class="tag">{{ \App\Models\VoiceProfile::STATUSES[$profile->status] ?? $profile->status }}</span>
                    @if ($prov)<span class="tag">{{ $prov['label'] }}</span>@endif
                    @if ($profile->voice_version)<span class="tag">Voice v{{ $profile->voice_version }}</span>@endif
                    <span class="tag">{{ $authProblem ? 'Authorization needed' : 'Authorized' }}</span></div>
            @endif
        </section>

        {{-- ============================================================ STEP 01 --}}
        @if ($step === 1)
        <section class="panel">
            <div class="kicker">Step 01 · Create voice identity</div>
            <div class="two">
                <div>
                    <label>Voice profile name<input wire:model="identity.name" maxlength="120" placeholder="e.g. President — Original Voice"></label>@error('identity.name')<small class="error">{{ $message }}</small>@enderror
                    <label>Associated character (now or later)<select wire:model="identity.character_id"><option value="">Associate later</option>@foreach ($characters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
                    <label>Voice description<textarea wire:model="identity.description" rows="3" maxlength="2000" placeholder="Warm, measured baritone; deliberate pace."></textarea></label>
                    <div class="two">
                        <label>Primary language<select wire:model="identity.primary_language">@foreach (\App\Models\VoiceProfile::LANGUAGES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                        <label>Accent<input wire:model="identity.accent" maxlength="120" placeholder="e.g. Québécois, Port-au-Prince"></label>
                    </div>
                    <label>Secondary languages</label>
                    <div class="bar">@foreach (\App\Models\VoiceProfile::LANGUAGES as $k => $l)<label class="check"><input type="checkbox" value="{{ $k }}" wire:model="identity.secondary_languages"> {{ $l }}</label>@endforeach</div>
                    <label>Vocal characteristics (comma-separated)<input wire:model="identity.characteristics" maxlength="300" placeholder="deep, raspy, calm"></label>
                    <p class="muted"><small>Interface languages and AI voice languages are different things: what a voice can speak depends on the provider you choose in Step 02.</small></p>
                </div>
                <div>
                    <div class="kicker">Speaker authorization</div>
                    <p>Cloning or training a human voice requires the speaker’s permission. This record stays confidential — it is never included in presets or shared pages.</p>
                    @if ($authz)
                        <div class="notice {{ $authz->state() !== 'active' ? 'warn' : '' }}">Authorization {{ $authz->state() }} · {{ $authz->speaker_name }} · {{ \App\Models\VoiceAuthorization::RELATIONSHIPS[$authz->relationship] ?? '' }}
                            <br><small>Scope: {{ collect(['project' => $authz->project_usage, 'commercial' => $authz->commercial_usage, 'cross-project' => $authz->cross_project_usage, 'sharing' => $authz->sharing_permission])->filter()->keys()->implode(', ') ?: 'none' }}{{ $authz->expires_at ? ' · expires '.$authz->expires_at->toDateString() : '' }}</small></div>
                        @if ($authz->state() === 'active')
                            <label>Revoke authorization — reason<input wire:model="revokeReason" maxlength="500"></label>@error('revokeReason')<small class="error">{{ $message }}</small>@enderror
                            <button type="button" wire:click="revokeAuthorization" wire:confirm="Revoke this speaker authorization? New generation with this voice will be blocked.">Revoke</button>
                        @endif
                        <details><summary>Audit history</summary>@foreach ($authz->history ?? [] as $h)<div class="keyrow"><span class="grow">{{ $h['event'] }} · {{ \Illuminate\Support\Str::limit($h['detail'], 80) }}</span><small>{{ \Illuminate\Support\Carbon::parse($h['at'])->format('Y-m-d H:i') }}</small></div>@endforeach</details>
                    @endif
                    @if ($profile && (! $authz || $authz->state() !== 'active'))
                        <label>Speaker name<input wire:model="auth.speaker_name" maxlength="120"></label>@error('auth.speaker_name')<small class="error">{{ $message }}</small>@enderror
                        <label>Relationship<select wire:model="auth.relationship">@foreach (\App\Models\VoiceAuthorization::RELATIONSHIPS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                        <label>Consent statement<textarea wire:model="auth.consent_statement" rows="3" maxlength="3000" placeholder="I, [name], authorize … to create and use an AI voice from my recordings for …"></textarea></label>@error('auth.consent_statement')<small class="error">{{ $message }}</small>@enderror
                        <div class="two">
                            <label class="check"><input type="checkbox" wire:model="auth.project_usage"> This project</label>
                            <label class="check"><input type="checkbox" wire:model="auth.commercial_usage"> Commercial use</label>
                            <label class="check"><input type="checkbox" wire:model="auth.cross_project_usage"> Other projects</label>
                            <label class="check"><input type="checkbox" wire:model="auth.sharing_permission"> Sharing</label>
                        </div>
                        <label>Expires (optional)<input type="date" wire:model="auth.expires_at"></label>@error('auth.expires_at')<small class="error">{{ $message }}</small>@enderror
                        <label class="check"><input type="checkbox" wire:model="auth.confirm"> I confirm I hold this permission and can provide it on request.</label>@error('auth.confirm')<small class="error">Confirmation is required.</small>@enderror
                        <button type="button" class="primary" wire:click="saveAuthorization">Record authorization</button>
                    @elseif (! $profile)
                        <p class="muted"><small>Save the identity first, then record the authorization.</small></p>
                    @endif
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ STEP 02 --}}
        @if ($step === 2 && $profile)
        <section class="panel">
            <div class="kicker">Step 02 · Select voice creation method</div>
            <div class="two">
                @foreach (['instant' => ['A. Instant Voice Cloning', 'Fast voice creation from relatively short recordings.', 'Secondary characters · auditions · production previews · rapid dialogue'], 'professional' => ['B. Professional Voice Training', 'Consistent voice quality for recurring characters.', 'Main characters · feature films · television series · long-term productions']] as $m => [$title, $lead, $for])
                    <div class="model">
                        <b>{{ $title }}</b><small>{{ $lead }}<br>Suitable for: {{ $for }}</small>
                        @foreach (\App\Services\Voice\VoiceStudio::providers($m) as $key => $pv)
                            @php($why = \App\Services\Voice\VoiceStudio::providerAvailable($pv))
                            <div class="panel" style="margin-top:8px">
                                <div class="bar"><b class="grow">{{ $pv['label'] }}</b><span class="tag">{{ $why ? 'Not available' : 'Available' }}</span></div>
                                <small>Provider: {{ $pv['provider'] }}<br>
                                    Languages: @foreach ($pv['languages'] as $lk => $st){{ \App\Models\VoiceProfile::LANGUAGES[$lk] }} ({{ $st }})@if (! $loop->last), @endif @endforeach<br>
                                    Minimum recording: {{ \App\Services\Voice\VoiceStudio::dur($pv['min_seconds']) }} · recommended: {{ \App\Services\Voice\VoiceStudio::dur($pv['recommended_seconds']) }}<br>
                                    Voice controls: {{ implode(', ', $pv['controls']) }}<br>
                                    Processing: {{ $pv['processing'] }}<br>
                                    Estimated cost: @if ($pv['price'] !== null)${{ number_format(\App\Services\Ai\VoiceStudioGenerator::cloneQuote($pv), 2) }} · {{ \App\Services\Voice\VoiceStudio::coins(\App\Services\Ai\VoiceStudioGenerator::cloneQuote($pv)) }} <x-coin/>@else set by the provider account @endif<br>
                                    Verification: {{ $pv['verification'] }}<br>Recurring cost: {{ $pv['recurring'] }}</small>
                                <details><summary>Limitations</summary><ul>@foreach ($pv['limitations'] as $l)<li><small>{{ $l }}</small></li>@endforeach</ul></details>
                                @if ($why)<div class="notice warn"><small>{{ $why }}</small></div>@endif
                                <button type="button" class="{{ $profile->provider_model === $key ? 'primary' : '' }}" wire:click="chooseMethod('{{ $m }}', '{{ $key }}')">{{ $profile->provider_model === $key ? 'Selected' : 'Select' }}</button>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <p class="muted"><small>Requirements come from the selected provider and model; provider voices cannot be moved to another provider.</small></p>
        </section>
        @endif

        {{-- ============================================================ STEP 03 --}}
        @if ($step === 3 && $profile)
        <section class="panel" x-data="cgVoiceRecorder($wire)">
            <div class="kicker">Step 03 · Prepare recording environment</div>
            <div class="two">
                <div>
                    @foreach (\App\Livewire\Voice\Studio::CHECKLIST as $k => $label)
                        <label class="check"><input type="checkbox" @checked($profile->checklist[$k] ?? false) wire:click="toggleCheck('{{ $k }}')"> {{ $label }}</label>
                    @endforeach
                    <div class="meter" aria-label="Checklist progress"><i style="width:{{ round(count(array_filter($profile->checklist ?? [])) / count(\App\Livewire\Voice\Studio::CHECKLIST) * 100) }}%"></i></div>
                </div>
                <div>
                    <label>Microphone<select x-model="device"><option value="">Default microphone</option><template x-for="d in devices" :key="d.deviceId"><option :value="d.deviceId" x-text="d.label || 'Microphone'"></option></template></select></label>
                    <div class="bar"><button type="button" class="primary" @click="start()" x-show="state === 'idle'">● Test recording</button><button type="button" @click="stop()" x-show="state !== 'idle'">■ Stop</button><span class="time" x-text="seconds.toFixed(1) + ' s'"></span></div>
                    <label>Input volume</label><div class="meter"><i :style="`width:${Math.round(level * 100)}%;background:${level > .9 ? '#ef9292' : '#79dfc2'}`"></i></div>
                    <template x-if="url"><audio :src="url" controls style="width:100%"></audio></template>
                    <template x-if="metrics">
                        <div class="notice" :class="(metrics.clip_pct > .5 || metrics.noise_db > -48 || metrics.rms_db < -38) && 'warn'">
                            Recording quality: <b x-text="(metrics.clip_pct > 5 || metrics.noise_db > -35) ? 'Unsuitable' : ((metrics.clip_pct > .5 || metrics.noise_db > -48 || metrics.rms_db < -38) ? 'Needs improvement' : 'Good')"></b>
                            <br><small x-text="`Peak ${(20*Math.log10(metrics.peak||1e-6)).toFixed(1)} dBFS · speech ${metrics.rms_db} dB · background ${metrics.noise_db} dB · clipping ${metrics.clip_pct}%`"></small>
                        </div>
                    </template>
                    <p class="error" x-text="error" x-show="error"></p>
                    <p class="muted"><small>The test recording stays in your browser and is not saved or charged.</small></p>
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ STEP 04 --}}
        @if ($step === 4 && $profile)
        @php($lang = $scripts['languages'][$scriptLang] ?? $scripts['languages']['en'])
        @php($sel = $profile->script['lines'] ?? [])
        <section class="panel">
            <div class="kicker">Step 04 · Prepare training dialogue (free)</div>
            <div class="bar"><label>Script language<select wire:model.live="scriptLang">@foreach ($scripts['languages'] as $k => $l)<option value="{{ $k }}">{{ $l['label'] }}</option>@endforeach</select></label>
                <span class="grow"></span><button type="button" wire:click="importScreenplay">Import screenplay dialogue</button>
                <button type="button" disabled title="AI-assisted script generation needs a text model that is not configured. Use the free library or write your own lines.">✦ Generate more with AI (not configured)</button></div>
            @if ($scriptLang !== 'en')<p class="muted"><small>{{ $lang['label'] }} scripts are studio-written and pending native-speaker review.</small></p>@endif
            <div class="three">
                @foreach ($scripts['categories'] as $ck => $cl)
                    <div class="model"><div class="bar"><b class="grow">{{ $cl }}</b><button type="button" wire:click="selectCategory('{{ $ck }}')">Select all</button></div>
                        @foreach ($lang['lines'][$ck] ?? [] as $i => $line)
                            @php($key = "{$scriptLang}|{$ck}|{$i}")
                            <label class="check"><input type="checkbox" @checked(in_array($key, $sel, true)) wire:click="toggleLine('{{ $key }}')"> <small>{{ $line }}</small></label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="kicker" style="margin-top:12px">Optional emotional recording categories</div>
            @if (($prov['emotional_recordings'] ?? 'optional') === 'avoid')<div class="notice warn">{{ $prov['label'] }} needs consistent neutral speech — do not record emotional categories for training.</div>@endif
            <div class="three">
                @foreach ($scripts['emotions'] as $ek => [$el, $howto])
                    @php($done = $samples->where('category', $ek)->where('status', '!=', 'rejected')->count())
                    <div class="model"><div class="bar"><b class="grow">{{ $loop->iteration }}. {{ $el }}</b><span class="tag">{{ $done ? '✓ '.$done.' recorded' : 'Not recorded' }}</span></div>
                        <small>“{{ $lang['emotion_lines'][$ek] ?? '' }}”<br><i>{{ $howto }}</i></small>
                        <a class="wbtn" href="{{ route('voice.studio', [$project, $profile, 'step' => 5, 'category' => $ek]) }}" wire:navigate>● Record</a>
                    </div>
                @endforeach
            </div>
            <label>Custom dialogue line<input wire:model="customLine" maxlength="500" wire:keydown.enter="addCustom"></label><button type="button" wire:click="addCustom">Add line</button>
            @foreach ($profile->script['custom'] ?? [] as $i => $line)<div class="keyrow"><span class="grow">{{ $line }}</span><button type="button" wire:click="removeCustom({{ $i }})">Remove</button></div>@endforeach
            <p class="muted"><small>{{ count($sel) + count($profile->script['custom'] ?? []) }} line(s) selected for recording.</small></p>
        </section>
        @endif

        {{-- ============================================================ STEP 05 --}}
        @if ($step === 5 && $profile)
        @php($readLines = collect($profile->script['lines'] ?? [])->map(function ($k) use ($scripts) { [$l, $c, $i] = explode('|', $k); return $scripts['languages'][$l]['lines'][$c][$i] ?? null; })->filter()->merge($profile->script['custom'] ?? [])->values())
        @php($cat = request('category', 'neutral'))
        <section class="panel" x-data="cgVoiceRecorder($wire, { category: @js($cat), transcript: @js($readLines->first() ?? ($scripts['languages'][$profile->primary_language]['emotion_lines'][$cat] ?? '')) })">
            <div class="kicker">Step 05 · Record or upload voice samples (free)</div>
            <div class="cols">
                <div>
                    <div class="bar"><button type="button" :class="source === 'record' && 'active'" @click="source = 'record'">● Record voice</button><label class="wbtn" style="margin:0">⇪ Upload voice<input type="file" accept="audio/*,.wav,.mp3,.m4a,.aac,.ogg,.flac" @change="pick($event)" hidden></label>
                        <select @change="if ($event.target.value) quick($event.target.value, $event.target.selectedOptions[0].text)" aria-label="Quick load"><option value="">↺ Quick load project audio…</option>@foreach ($quickLoad as $a)@if ($a->currentVersion)<option value="{{ route('assets.file', $a->currentVersion) }}">{{ \Illuminate\Support\Str::limit($a->title, 50) }}</option>@endif @endforeach</select></div>
                    <div class="notice"><b>Read:</b> <span x-text="transcript"></span></div>
                    <label>Transcription<textarea x-model="transcript" rows="2" maxlength="2000"></textarea></label>
                    <div class="bar">
                        <label>Microphone<select x-model="device"><option value="">Default microphone</option><template x-for="d in devices" :key="d.deviceId"><option :value="d.deviceId" x-text="d.label || 'Microphone'"></option></template></select></label>
                        <button type="button" class="primary" @click="start()" x-show="state === 'idle'">● Record</button>
                        <button type="button" @click="pause()" x-show="state === 'recording'">❚❚ Pause</button>
                        <button type="button" @click="resume()" x-show="state === 'paused'">▶ Resume</button>
                        <button type="button" @click="stop()" x-show="state !== 'idle'">■ Stop</button>
                        <span class="time" x-text="seconds.toFixed(1) + ' s'"></span>
                    </div>
                    <div class="meter"><i :style="`width:${Math.round(level * 100)}%;background:${level > .9 ? '#ef9292' : '#79dfc2'}`"></i></div>
                    <template x-if="blob">
                        <div class="panel">
                            <canvas x-ref="wave" style="aspect-ratio:auto;height:70px"></canvas>
                            <audio :src="url" controls style="width:100%"></audio>
                            <div class="two">
                                <label>Name<input x-model="name" maxlength="120"></label>
                                <label>Recording category<select x-model="category">@foreach ($scripts['emotions'] as $ek => [$el])<option value="{{ $ek }}">{{ $el }}</option>@endforeach</select></label>
                                <label>Trim start (s)<input type="number" step="0.1" min="0" x-model.number="proc.trimStart"></label>
                                <label>Trim end (s)<input type="number" step="0.1" min="0" x-model.number="proc.trimEnd"></label>
                            </div>
                            <div class="bar"><label class="check"><input type="checkbox" x-model="proc.trimSilence"> Trim silence</label><label class="check"><input type="checkbox" x-model="proc.normalize"> Normalise volume</label><label class="check"><input type="checkbox" x-model="proc.gate"> Noise gate</label></div>
                            <small class="muted" x-show="metrics" x-text="metrics && `${metrics.duration} s · speech ${metrics.rms_db} dB · background ${metrics.noise_db} dB · clipping ${metrics.clip_pct}% · silence ${metrics.silence_pct}%`"></small>
                            <div class="bar"><button type="button" class="primary" @click="save()" :disabled="saving" x-text="saving ? 'Saving…' : 'Save recording'"></button><button type="button" @click="discard()">Re-record / discard</button></div>
                            <small class="muted">Free local processing: the original is saved unchanged; a prepared 24 kHz mono WAV is stored as a separate version for training.</small>
                        </div>
                    </template>
                    <p class="error" x-text="error" x-show="error"></p>
                </div>
                <div>
                    <div class="kicker">Lines to read</div>
                    @forelse ($readLines as $line)<button type="button" class="choice" style="width:100%;margin-bottom:4px" @click="transcript = @js($line)"><small>{{ $line }}</small></button>@empty<p class="muted"><small>Select lines in Step 04, or read freely.</small></p>@endforelse
                </div>
            </div>
        </section>
        @endif

        {{-- ============================================================ STEPS 05–06: sample list --}}
        @if (in_array($step, [5, 6], true) && $profile)
        <section class="panel">
            <div class="kicker">{{ $step === 6 ? 'Step 06 · Validate audio quality (free, local)' : 'Recordings' }}</div>
            <div class="three" style="margin-bottom:8px">
                <div class="stat"><small>Total collected</small><b>{{ \App\Services\Voice\VoiceStudio::dur($coverage['total_seconds']) }}</b></div>
                <div class="stat"><small>Total usable</small><b>{{ \App\Services\Voice\VoiceStudio::dur($coverage['accepted_seconds']) }}</b></div>
                <div class="stat"><small>Preparation progress</small><b>{{ $coverage['percent'] }}%</b></div>
            </div>
            @forelse ($samples as $s)
                <div class="model" wire:key="smp-{{ $s->id }}" style="margin-bottom:8px">
                    <div class="bar"><input value="{{ $s->name }}" wire:change="setSample({{ $s->id }}, 'name', $event.target.value)" style="max-width:240px" aria-label="Rename">
                        <span class="tag">{{ \App\Models\VoiceSample::STATUSES[$s->status] }}</span><small>{{ $s->duration }} s · {{ $s->source }} · session {{ $s->session }}</small><span class="grow"></span>
                        <select wire:change="setSample({{ $s->id }}, 'category', $event.target.value)" aria-label="Category" style="max-width:150px">@foreach ($scripts['emotions'] as $ek => [$el])<option value="{{ $ek }}" @selected($s->category === $ek)>{{ $el }}</option>@endforeach</select>
                        <select wire:change="setSample({{ $s->id }}, 'language', $event.target.value)" aria-label="Language" style="max-width:130px">@foreach (\App\Models\VoiceProfile::LANGUAGES as $k => $l)<option value="{{ $k }}" @selected($s->language === $k)>{{ $l }}</option>@endforeach</select>
                        <button type="button" wire:click="deleteSample({{ $s->id }})" wire:confirm="Remove this recording from the voice? The files stay in the project library.">Delete</button></div>
                    <div class="two">
                        <div><small>Original</small>@if ($s->asset?->currentVersion)<audio src="{{ route('assets.file', $s->asset->currentVersion) }}" controls preload="none" style="width:100%"></audio>@endif</div>
                        <div><small>Prepared (training) version</small>@if ($s->processed?->currentVersion)<audio src="{{ route('assets.file', $s->processed->currentVersion) }}" controls preload="none" style="width:100%"></audio>@else<small class="muted"> — none; record or upload again to prepare.</small>@endif</div>
                    </div>
                    <label>Transcription<input value="{{ $s->transcript }}" wire:change="setSample({{ $s->id }}, 'transcript', $event.target.value)" maxlength="2000"></label>
                    <div class="bar"><label class="check"><input type="checkbox" @checked($s->checks['confirmed'] ?? false) wire:click="setCheck({{ $s->id }}, 'confirmed', {{ ($s->checks['confirmed'] ?? false) ? 'false' : 'true' }})"> One speaker, no music (listened)</label>
                        <label class="check"><input type="checkbox" @checked($s->checks['multiple_speakers'] ?? false) wire:click="setCheck({{ $s->id }}, 'multiple_speakers', {{ ($s->checks['multiple_speakers'] ?? false) ? 'false' : 'true' }})"> Has other speakers</label>
                        <label class="check"><input type="checkbox" @checked($s->checks['music'] ?? false) wire:click="setCheck({{ $s->id }}, 'music', {{ ($s->checks['music'] ?? false) ? 'false' : 'true' }})"> Has music</label></div>
                    @foreach ($s->issues ?? [] as $i)<div class="notice {{ $i['sev'] === 'reject' ? 'warn' : '' }}" style="margin-top:4px"><small><b>{{ $i['issue'] }}</b> {{ $i['fix'] }}</small></div>@endforeach
                </div>
            @empty
                <p class="muted">No recordings yet.</p>
            @endforelse
            @if ($step === 6)<p class="muted"><small>Multiple speakers and music cannot be detected locally — confirm them by listening. Paid AI enhancement (voice isolation) is not configured; free local trim, silence removal, noise gate, normalisation and WAV conversion are applied when you save a recording.</small></p>@endif
        </section>
        @endif

        {{-- ============================================================ STEP 07 --}}
        @if ($step === 7 && $profile)
        <section class="panel cg35">
            <div class="kicker">Step 07 · Training coverage dashboard</div>
            <div class="v35-grid">
                @foreach (['Total recordings' => $coverage['total'], 'Accepted' => $coverage['accepted'], 'Needs improvement' => $coverage['improve'], 'Rejected' => $coverage['rejected'],
                    'Total recorded' => \App\Services\Voice\VoiceStudio::dur($coverage['total_seconds']), 'Total accepted' => \App\Services\Voice\VoiceStudio::dur($coverage['accepted_seconds']),
                    'Minimum required' => $prov ? \App\Services\Voice\VoiceStudio::dur($coverage['min_seconds']) : '—', 'Recommended' => $prov ? \App\Services\Voice\VoiceStudio::dur($coverage['recommended_seconds']) : '—',
                    'Remaining required' => $prov ? \App\Services\Voice\VoiceStudio::dur($coverage['remaining_seconds']) : '—', 'Authorization' => $coverage['authorization']] as $k => $v)
                    <div class="v35-stat"><small>{{ $k }}</small><strong>{{ $v }}</strong></div>
                @endforeach
            </div>
            <p>Preparation progress: <b>{{ $coverage['percent'] }}%</b> of minimum · {{ $coverage['recommended_percent'] }}% of recommended</p>
            <div class="v35-track"><i style="width:{{ $coverage['percent'] }}%"></i></div>
            <p>Readiness: <b class="{{ $coverage['state'] === 'Ready for Training' ? 'v35-ok' : ($coverage['state'] === 'Almost Ready' ? 'v35-warn' : 'v35-bad') }}">{{ $coverage['state'] }}</b> · Audio consistency: {{ $coverage['consistent'] ? 'consistent' : 'inconsistent levels between recordings' }}</p>
            <div class="v35-row"><small>Language coverage:</small>@forelse ($coverage['languages'] as $l => $sec)<span class="tag">{{ \App\Models\VoiceProfile::LANGUAGES[$l] ?? $l }} · {{ \App\Services\Voice\VoiceStudio::dur($sec) }}</span>@empty<small>none</small>@endforelse</div>
            <div class="v35-row"><small>Category coverage:</small>@forelse ($coverage['categories'] as $c => $n)<span class="tag">{{ $scripts['emotions'][$c][0] ?? $c }} · {{ $n }}</span>@empty<small>none</small>@endforelse</div>
            @foreach ($coverage['missing'] as $m)<p class="v35-warn">! {{ $m }}</p>@endforeach
        </section>
        @endif

        {{-- ============================================================ STEPS 08–09 --}}
        @if (in_array($step, [8, 9], true) && $profile)
        <section class="panel">
            <div class="kicker">{{ $step === 8 ? 'Step 08 · Configure voice cloning or training' : 'Step 09 · Confirm and start' }}</div>
            @if (! $prov)
                <p>Choose a method and provider in <button type="button" class="v35-link" wire:click="go(2)">Step 02</button>.</p>
            @else
                <div class="two">
                    <div class="model"><b>{{ $prov['label'] }}</b><small>Method: {{ $profile->method === 'professional' ? 'Professional Voice Training' : 'Instant Voice Cloning' }}<br>
                        Required inputs: speaker authorization, at least {{ \App\Services\Voice\VoiceStudio::dur($prov['min_seconds']) }} of accepted prepared recordings{{ $prov['max_pack_seconds'] ? ' (up to '.\App\Services\Voice\VoiceStudio::dur($prov['max_pack_seconds']).' are sent)' : '' }}<br>
                        Language: {{ \App\Models\VoiceProfile::LANGUAGES[$profile->primary_language] }} — {{ $prov['languages'][$profile->primary_language] ?? 'not validated' }}<br>
                        Supported voice settings: {{ implode(', ', $prov['controls']) }}<br>Processing time: {{ $prov['processing'] }}<br>
                        Recurring provider cost / voice storage: {{ $prov['recurring'] }}</small>
                        <details><summary>Limitations</summary><ul>@foreach ($prov['limitations'] as $l)<li><small>{{ $l }}</small></li>@endforeach</ul></details>
                        <small class="muted">Advanced provider settings stay in AI Generation Presets / server configuration.</small></div>
                    <div>
                        <div class="kicker">Recordings included</div>
                        @foreach ($samples->where('status', 'ready') as $s)<div class="keyrow"><span class="grow">{{ $s->name }}</span><small>{{ $s->duration }} s · {{ \App\Models\VoiceProfile::LANGUAGES[$s->language] ?? '' }}</small></div>@endforeach
                        <p>Readiness: <b>{{ $coverage['state'] }}</b></p>
                        @foreach ($coverage['missing'] as $m)<p class="error"><small>! {{ $m }}</small></p>@endforeach
                    </div>
                </div>
                @if ($step === 9)
                    @php($why = \App\Services\Voice\VoiceStudio::providerAvailable($prov))
                    <div class="panel">
                        <div class="kicker">Itemized quotation</div>
                        @if ($prov['price'] !== null)
                            <div class="keyrow"><span class="grow">{{ $prov['label'] }} — one voice</span><b>${{ number_format((float) $prov['price'], 2) }}</b></div>
                            <div class="keyrow"><span class="grow">Provider preview sample ({{ mb_strlen(\App\Services\Ai\VoiceStudioGenerator::PREVIEW) }} characters)</span><b>${{ number_format($cloneQuote - $prov['price'], 4) }}</b></div>
                            <div class="keyrow"><span class="grow"><b>Total</b> (fal.ai list price)</span><b>${{ number_format($cloneQuote, 2) }} · {{ \App\Services\Voice\VoiceStudio::coins($cloneQuote) }} <x-coin/></b></div>
                        @else
                            <p>Pricing is set by the provider account.</p>
                        @endif
                        <small class="muted">Coins shown at the configured rate (local ledger; real generations are not debited in coins yet). One request, no automatic retry. A failed request does not start another paid operation.</small>
                        @if ($why)<div class="notice warn">{{ $why }}</div>@endif
                        <div class="bar" style="margin-top:8px">
                            <button type="button" class="primary" wire:click="confirmClone" wire:confirm="Start the paid {{ $prov['label'] }} request (about ${{ number_format((float) $cloneQuote, 2) }})?" @disabled($why || $coverage['state'] !== 'Ready for Training' || in_array($profile->status, ['queued', 'cloning', 'training', 'processing'], true))>Confirm &amp; start</button>
                            @if ($profile->status === 'queued')<button type="button" wire:click="cancelJob">Cancel</button>@endif
                        </div>
                    </div>
                    <div class="kicker">Status</div>
                    @forelse ($gens as $g)<div class="keyrow"><span class="grow">{{ str_replace('_', ' ', $g->purpose) }} · {{ $g->model }}</span><small>{{ $g->statusLabel() }}{{ $g->error ? ' — '.\Illuminate\Support\Str::limit($g->error, 120) : '' }}</small></div>@empty<small class="muted">Nothing submitted yet.</small>@endforelse
                    @if (in_array($profile->status, ['queued', 'cloning', 'training', 'processing'], true))<div wire:poll.5s></div>@endif
                @endif
            @endif
        </section>
        @endif

        {{-- ============================================================ STEP 10 --}}
        @if ($step === 10 && $profile)
        @php($testLines = collect($scripts['languages'][$test['language']]['emotion_lines'] ?? []))
        <section class="panel">
            <div class="kicker">Step 10 · Test and compare voice</div>
            @if (! $profile->provider_voice_id)
                <p>There is no generated voice yet. Complete Step 09 first.</p>
            @else
                <div class="two">
                    <div>
                        <label>Test dialogue<textarea wire:model.live.debounce.400ms="test.text" rows="3" maxlength="1000"></textarea></label>
                        <div class="bar"><select wire:change="useTestLine($event.target.value)" aria-label="Predefined test dialogue"><option value="">Predefined dialogue…</option>@foreach ($testLines as $l)<option>{{ $l }}</option>@endforeach</select>
                            <select wire:change="useTestLine($event.target.value)" aria-label="Screenplay dialogue"><option value="">Screenplay dialogue…</option>@foreach ($screenplay as $l)<option>{{ \Illuminate\Support\Str::limit($l, 120, '') }}</option>@endforeach</select></div>
                        <div class="two">
                            <label>Language<select wire:model.live="test.language">@foreach (\App\Models\VoiceProfile::LANGUAGES as $k => $l)<option value="{{ $k }}">{{ $l }} ({{ $prov['languages'][$k] ?? 'not validated' }})</option>@endforeach</select></label>
                            <label>Emotional performance<select wire:model="test.emotion">@foreach ($prov['emotions'] ?? [] as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select></label>
                            <label>Speed<input type="number" step="0.05" min="0.5" max="2" wire:model="test.speed"></label>
                            <label>Pitch<input type="number" step="1" min="-12" max="12" wire:model="test.pitch"></label>
                        </div>
                        <small class="muted">Whispering, shouting and sarcasm are not provider emotions for this model; use performance presets as delivery guidance.</small>
                        <div class="bar"><button type="button" class="primary" wire:click="openQuote('test')" @disabled(trim($test['text']) === '')>Generate test sample…</button></div>
                        @if ($quoting === 'test')
                            <div class="notice">Quotation: MiniMax Speech-02 HD · {{ mb_strlen($test['text']) }} characters · <b>${{ number_format((float) $testQuote, 4) }}</b> · {{ \App\Services\Voice\VoiceStudio::coins($testQuote) }} <x-coin/>. One request, no retry.
                                <div class="bar"><button type="button" class="primary" wire:click="confirmTest">Confirm &amp; generate</button><button type="button" wire:click="$set('quoting', '')">Cancel</button></div></div>
                        @endif
                    </div>
                    <div>
                        <div class="kicker">Original human voice | Generated AI voice</div>
                        @php($orig = $samples->where('status', 'ready')->first())
                        <div class="two">
                            <div><small>Original</small>@if ($orig?->asset?->currentVersion)<audio src="{{ route('assets.file', $orig->asset->currentVersion) }}" controls preload="none" style="width:100%"></audio>@endif</div>
                            <div><small>Provider preview (v{{ $profile->voice_version }})</small>@if ($profile->preview_asset_id && ($pa = $generated[$profile->preview_asset_id] ?? null)?->currentVersion)<audio src="{{ route('assets.file', $pa->currentVersion) }}" controls preload="none" style="width:100%"></audio>@else<small class="muted"> none</small>@endif</div>
                        </div>
                        @foreach (array_reverse($profile->review['tests'] ?? []) as $t)
                            @php($ta = $generated[$t['asset_id']] ?? null)
                            <div class="keyrow"><span class="grow"><small>v{{ $t['voice_version'] }} · {{ $t['params']['emotion'] ?? 'auto' }} · {{ \Illuminate\Support\Str::limit($t['text'], 60) }}</small></span></div>
                            @if ($ta?->currentVersion)<audio src="{{ route('assets.file', $ta->currentVersion) }}" controls preload="none" style="width:100%"></audio>@endif
                        @endforeach
                        @if (in_array('voice_test', $gens->filter->isRunning()->pluck('purpose')->all(), true))<p class="muted" wire:poll.5s>Test sample in progress…</p>@endif
                    </div>
                </div>
                <div class="kicker" style="margin-top:12px">Manual assessment (optional)</div>
                <div class="three">@foreach (\App\Livewire\Voice\Studio::ASSESSMENT as $k => $l)<label>{{ $l }}<select wire:model="assessment.{{ $k }}"><option value="">—</option>@for ($i = 1; $i <= 5; $i++)<option value="{{ $i }}">{{ $i }} / 5</option>@endfor</select></label>@endforeach</div>
                <small class="muted">These are your own ratings. CG Studio does not measure similarity automatically; any future AI assessment would be an estimate, not a guaranteed accuracy measurement.</small>
            @endif
        </section>
        @endif

        {{-- ============================================================ STEP 11 --}}
        @if ($step === 11 && $profile)
        <section class="panel">
            <div class="kicker">Step 11 · Review and approve</div>
            @if (! $profile->provider_voice_id)
                <p>No generated voice to review yet.</p>
            @else
                <p>Voice v{{ $profile->voice_version }} · current decision: <b>{{ \App\Models\VoiceProfile::STATUSES[$profile->status] ?? $profile->status }}</b></p>
                <div class="three">@foreach (\App\Livewire\Voice\Studio::REJECT_REASONS as $r)<label class="check"><input type="checkbox" value="{{ $r }}" wire:model.live="reasons"> {{ $r }}</label>@endforeach</div>
                @if ($reasons)<div class="notice"><b>Recommended corrective actions</b>@foreach (array_unique(array_map(fn ($r) => \App\Livewire\Voice\Studio::ACTIONS[$r], $reasons)) as $act)<br><small>• {{ $act }}</small>@endforeach<br><small>Every new paid operation (retraining, new tests) needs its own quotation and confirmation.</small></div>@endif
                <label>Review notes<textarea wire:model="reviewNotes" rows="2" maxlength="2000"></textarea></label>
                <div class="bar">
                    <button type="button" class="primary" wire:click="approve" @disabled($authProblem)>Approve</button>
                    <button type="button" wire:click="needsImprovement">Needs improvement</button>
                    <button type="button" wire:click="reject">Reject</button>
                </div>
                @if ($authProblem)<div class="notice warn">{{ $authProblem }}</div>@endif
                @foreach (array_reverse($profile->review['history'] ?? []) as $h)<div class="keyrow"><span class="grow">{{ $h['decision'] }} · v{{ $h['voice_version'] }}</span><small>{{ \Illuminate\Support\Carbon::parse($h['at'])->format('Y-m-d H:i') }}</small></div>@endforeach
            @endif
        </section>
        @endif

        {{-- ============================================================ STEP 12 --}}
        @if ($step === 12 && $profile)
        <section class="panel">
            <div class="kicker">Step 12 · Save as voice preset (free)</div>
            @if ($profile->status !== 'approved')
                <p>Approve the voice in Step 11 first. Saving an approved voice never triggers training charges.</p>
            @else
                <div class="two">
                    <div>
                        <b>A. Voice identity preset</b>
                        <label>Preset name<input wire:model="presetForm.name" maxlength="120"></label>
                        <label>Voice description<textarea wire:model="presetForm.description" rows="2" maxlength="2000"></textarea></label>
                        <label>Character association<select wire:model="presetForm.character_id"><option value="">None</option>@foreach ($characters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
                        <div class="two">
                            <label>Default emotion<select wire:model="presetForm.emotion">@foreach ($prov['emotions'] ?? [] as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select></label>
                            <label>Default speed<input type="number" step="0.05" min="0.5" max="2" wire:model="presetForm.speed"></label>
                            <label>Default pitch<input type="number" step="1" min="-12" max="12" wire:model="presetForm.pitch"></label>
                            <label>Default intensity<input type="number" step="0.1" min="0" max="2" wire:model="presetForm.intensity"></label>
                        </div>
                        <label>Pronunciation settings<textarea wire:model="presetForm.pronunciation" rows="2" maxlength="1000" placeholder="e.g. Port-au-Prince = por-o-PRANS"></textarea></label>
                        <div class="bar"><button type="button" class="primary" wire:click="saveIdentityPreset(false)">Save as new preset</button><button type="button" wire:click="saveIdentityPreset(true)">Save as new version</button></div>
                        <small class="muted">Private by default. Raw recordings, authorization records and provider credentials are never part of a preset.</small>
                    </div>
                    <div>
                        <b>B. Voice performance preset</b>
                        <label>Name<input wire:model="perfForm.name" maxlength="120" placeholder="e.g. Presidential speech"></label>
                        <div class="two">
                            <label>Emotion<select wire:model="perfForm.emotion"><option value="">Guidance only</option>@foreach ($prov['emotions'] ?? [] as $e)<option value="{{ $e }}">{{ ucfirst($e) }}</option>@endforeach</select></label>
                            <label>Speed<input type="number" step="0.05" min="0.5" max="2" wire:model="perfForm.speed"></label>
                            <label>Pitch<input type="number" step="1" min="-12" max="12" wire:model="perfForm.pitch"></label>
                            <label>Intensity<input type="number" step="0.1" min="0" max="2" wire:model="perfForm.intensity"></label>
                        </div>
                        <label>Delivery guidance<input wire:model="perfForm.guidance" maxlength="200" placeholder="whispering, sarcastic…"></label>
                        <button type="button" wire:click="savePerformancePreset">Save performance preset</button>
                        <b style="display:block;margin-top:12px">C. Combined character voice preset</b>
                        <label>Voice identity<select wire:model="combine.identity"><option value="">Choose…</option>@foreach ($myPresets->where('field', 'voice|identity') as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></label>
                        <label>Performance<select wire:model="combine.performance"><option value="">Choose…</option>@foreach ($perfPresets as $x)<option value="{{ $x->id }}">{{ $x->name }}{{ $x->user_id ? '' : ' (standard)' }}</option>@endforeach</select></label>
                        <button type="button" wire:click="saveCombined" @disabled(! $combine['identity'] || ! $combine['performance'])>Save combined preset</button>
                        <small class="muted">Train once, reuse with any compatible performance — no retraining.</small>
                    </div>
                </div>
                <div class="kicker" style="margin-top:12px">Speech-to-speech (perform the line yourself)</div>
                <div class="bar"><select wire:model="stsAsset" aria-label="Performance"><option value="">Choose a recorded performance…</option>@foreach ($samples as $s)<option value="{{ $s->asset_id }}">{{ $s->name }} ({{ $s->duration }} s)</option>@endforeach @foreach ($quickLoad as $a)<option value="{{ $a->id }}">{{ \Illuminate\Support\Str::limit($a->title, 50) }}</option>@endforeach</select>
                    <select wire:model="stsModel">@foreach ($stsModels as $id => $m)<option value="{{ $id }}">{{ $m['label'] }} · ${{ $m['price'] }}/min</option>@endforeach</select>
                    <button type="button" wire:click="openQuote('sts')" @disabled(! $stsAsset)>Convert…</button></div>
                @if ($quoting === 'sts')<div class="notice">Quotation: {{ $stsModels[$stsModel]['label'] ?? '' }} · billed per minute of audio (about $0.01–0.02 per minute). The approved reference recordings are used as the target voice. <div class="bar"><button type="button" class="primary" wire:click="confirmSts">Confirm &amp; convert</button><button type="button" wire:click="$set('quoting', '')">Cancel</button></div></div>@endif
                @foreach (array_reverse($profile->review['conversions'] ?? []) as $cv)@php($ca = $generated[$cv['asset_id']] ?? null)@if ($ca?->currentVersion)<div class="two"><small>Converted performance</small><audio src="{{ route('assets.file', $ca->currentVersion) }}" controls preload="none" style="width:100%"></audio></div>@endif @endforeach
            @endif

            <div class="kicker" style="margin-top:12px">My character voice presets</div>
            @forelse ($myPresets as $x)
                <div class="keyrow" wire:key="vp-{{ $x->id }}"><span class="grow">{{ $x->name }} <small class="muted">· {{ \App\Services\Voice\VoiceStudio::PRESET_FIELDS[$x->field] ?? $x->field }} · {{ $x->meta['canonical_id'] ?? '' }}{{ ($x->meta['archived'] ?? false) ? ' · archived' : '' }}</small></span>
                    <button type="button" wire:click="duplicatePreset({{ $x->id }})">Duplicate</button><button type="button" wire:click="archivePreset({{ $x->id }})">{{ ($x->meta['archived'] ?? false) ? 'Restore' : 'Archive' }}</button></div>
            @empty
                <small class="muted">None yet.</small>
            @endforelse
            <div class="kicker" style="margin-top:12px">Associate with character</div>
            @foreach ($characters as $c)
                <div class="keyrow"><span class="grow">{{ $c->name }}</span>
                    <select wire:change="associate({{ $c->id }}, $event.target.value || null)" aria-label="Default voice preset for {{ $c->name }}" style="max-width:320px"><option value="">No character voice preset (existing voice kept)</option>@foreach ($myPresets->whereIn('field', ['voice|identity', 'voice|combined'])->reject(fn ($x) => $x->meta['archived'] ?? false) as $x)<option value="{{ $x->id }}" @selected($c->default_voice_preset_id === $x->id)>{{ $x->name }}</option>@endforeach</select></div>
            @endforeach
        </section>
        @endif

        <section class="panel d34-nav" style="position:sticky;bottom:0">
            <div class="bar">
                <button type="button" wire:click="back" @disabled($step === 1)>← Back</button>
                <button type="button" wire:click="saveDraft">Save draft</button>
                <a class="wbtn" href="{{ route('generation.voices', $project) }}" wire:navigate>Cancel</a>
                <span class="grow"></span>
                <a class="wbtn" href="{{ route('wiki.index', ['q' => 'voice']) }}" wire:navigate>? Mini Wiki</a>
                <button type="button" class="primary" wire:click="next" @disabled($step === 12)>Next →</button>
            </div>
        </section>
    </div>
</div>
