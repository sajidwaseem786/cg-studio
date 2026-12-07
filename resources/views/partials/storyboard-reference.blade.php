{{--
    Persistent storyboard reference for a shot. Reused by the Shot Reference View now and by
    the Start & End Frame workspace (Module 5) so the approved panel stays visible while framing.
    Expects: $panel (StoryboardPanel with asset.currentVersion), $project, optional $characterRefs.
--}}
<aside class="sb-reference" aria-label="Storyboard reference for {{ $panel->code() }}">
    <div class="row between">
        <span class="eyebrow">STORYBOARD REFERENCE · {{ $panel->code() }}</span>
        <span class="status status-{{ $panel->status }}">{{ $panel->statusLabel() }}</span>
    </div>
    <div class="sb-reference-img">
        @if ($panel->asset?->currentVersion)
            <img src="{{ route('assets.file', $panel->asset->currentVersion) }}" alt="Storyboard {{ $panel->code() }}">
        @else
            <span>No storyboard image</span>
        @endif
    </div>
    <dl class="meta">
        <dt>Shot</dt><dd>{{ $panel->framingLabel() }} · {{ \App\Models\StoryboardPanel::ANGLES[$panel->angle] ?? '' }} · {{ \App\Models\StoryboardPanel::MOVEMENTS[$panel->movement] ?? '' }}</dd>
        <dt>Location</dt><dd>{{ $panel->location }}{{ $panel->time_of_day ? ' — ' . $panel->time_of_day : '' }}</dd>
        <dt>Action</dt><dd>{{ $panel->action ?: '—' }}</dd>
        @if ($panel->dialogue)<dt>Dialogue</dt><dd>{{ $panel->dialogue }}</dd>@endif
        <dt>Characters</dt><dd>{{ implode(', ', $panel->characters ?? []) ?: '—' }}</dd>
        @if ($panel->notes)<dt>Director notes</dt><dd>{{ $panel->notes }}</dd>@endif
        <dt>Duration</dt><dd>{{ rtrim(rtrim(number_format($panel->duration_seconds, 1), '0'), '.') }} s</dd>
        @if ($panel->asset)<dt>Image</dt><dd>v{{ $panel->asset->currentVersion?->version }} · <a href="{{ route('assets.show', [$project, $panel->asset]) }}" wire:navigate>Asset Library →</a></dd>@endif
    </dl>
    @if (! empty($characterRefs) && count($characterRefs))
        <p class="field">Approved character references</p>
        <div class="mini-refs">
            @foreach ($characterRefs as $ref)
                @if ($ref->currentVersion)<img src="{{ route('assets.file', $ref->currentVersion) }}" alt="{{ $ref->title }}" title="{{ $ref->title }}">@endif
            @endforeach
        </div>
    @endif
</aside>
