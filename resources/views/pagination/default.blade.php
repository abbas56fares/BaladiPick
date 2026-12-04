@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3 flex-wrap" aria-label="Pagination">
        <p class="text-xs text-ink-3 tnum">
            Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}
        </p>

        <div class="flex items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="inline-flex items-center min-h-touch px-4 text-sm font-semibold rounded-control
                             border border-line text-ink-3">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                   class="inline-flex items-center min-h-touch px-4 text-sm font-semibold rounded-control
                          border border-line bg-surface text-ink hover:bg-sunken">Previous</a>
            @endif

            <span class="text-xs text-ink-2 tnum px-1">
                {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}
            </span>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                   class="inline-flex items-center min-h-touch px-4 text-sm font-semibold rounded-control
                          border border-line bg-surface text-ink hover:bg-sunken">Next</a>
            @else
                <span class="inline-flex items-center min-h-touch px-4 text-sm font-semibold rounded-control
                             border border-line text-ink-3">Next</span>
            @endif
        </div>
    </nav>
@endif
