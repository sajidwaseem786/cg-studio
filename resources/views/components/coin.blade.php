@props(['q' => null])
<span class="cg30-coin-unit" title="CG coins" @if ($q) data-qualifier="{{ $q }}" @endif><span class="cg30-coin-sr"> {{ $q ? $q.' ' : '' }}coins</span></span>
