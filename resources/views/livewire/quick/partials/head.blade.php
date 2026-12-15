{{-- Prototype page head + "How it works" guide for a Quick Creation tool. --}}
<div class="pagehead"><div><div class="eyebrow">QUICK CREATION</div><h1>{{ $h }}</h1><p>{{ $lead }}</p></div>@if (! empty($action)){!! $action !!}@else<span class="pagebadge">Standalone tool</span>@endif</div>
<aside class="cg25-pageguide" aria-label="How this workspace works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>{{ $guide }}</p></div></aside>
<x-cgux-bar />
@if ($notice)<p class="note" role="status">{{ $notice }}</p>@endif
