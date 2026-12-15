@props(['title', 'lead' => null, 'eyebrow' => null, 'project' => null, 'badge' => 'Project workspace'])
{{-- Page header of the V1.23 prototype: eyebrow, title, one-line purpose; actions (or the "Project workspace" badge) on the right. --}}
<div class="pagehead">
    <div>
        <div class="eyebrow">{{ $eyebrow ?? ($project ? 'PROJECT / '.mb_strtoupper($project->title) : 'PROJECT') }}</div>
        <h1>{{ $title }}</h1>
        @if ($lead)<p>{{ $lead }}</p>@endif
    </div>
    @if ($slot->isEmpty())
        <span class="pagebadge">{{ $badge }}</span>
    @else
        <div class="toolbar" style="margin:0;justify-content:flex-end">{{ $slot }}</div>
    @endif
</div>
<x-cgux-bar />
