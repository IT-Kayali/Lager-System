@if ($paginator->total() > 0)
    <nav class="pg" aria-label="Seiten">
        <span class="num">{{ $paginator->firstItem() ?? 0 }} bis {{ $paginator->lastItem() ?? 0 }} von {{ $paginator->total() }}</span>
        @if ($paginator->hasPages())
            <a class="btn ic" @if ($paginator->onFirstPage()) aria-disabled="true" @else href="{{ $paginator->previousPageUrl() }}" rel="prev" data-live-link data-live-top @endif aria-label="Vorherige Seite"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
            <span class="num">Seite {{ $paginator->currentPage() }} von {{ $paginator->lastPage() }}</span>
            <a class="btn ic" @if ($paginator->hasMorePages()) href="{{ $paginator->nextPageUrl() }}" rel="next" data-live-link data-live-top @else aria-disabled="true" @endif aria-label="Nächste Seite"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
        @endif
    </nav>
@endif
