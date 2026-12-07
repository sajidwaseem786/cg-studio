@if ($paginator->hasPages())
    <nav class="pager" role="navigation" aria-label="Pagination">
        <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled($paginator->onFirstPage()) aria-label="Previous page">‹ Previous</button>
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="muted">…</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    <button type="button" wire:key="page-{{ $page }}" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                        @class(['active' => $page == $paginator->currentPage()]) @if ($page == $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</button>
                @endforeach
            @endif
        @endforeach
        <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages()) aria-label="Next page">Next ›</button>
        <small class="muted">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</small>
    </nav>
@endif
