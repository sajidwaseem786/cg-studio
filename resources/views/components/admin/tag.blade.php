@props(['s'])
{{-- Status tag colouring of the prototype (`tag`). --}}
@php $s = (string) $s; $c = preg_match('/Enabled|Succeeded|Public|Active|Closed|Ready|Settled|Published|Resolved|Completed|Approved|Configured/', $s) ? 'good' : (preg_match('/Restricted|Failed|Flagged|Suspended|Disabled|Rejected|Stopped|Cancelled/', $s) ? 'bad' : 'warn'); @endphp
<span class="tag {{ $c }}">{{ $s }}</span>
