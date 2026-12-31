@php
    $paginator = $paginator ?? null;
@endphp
@if ($paginator)
    <nav
        class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm"
        aria-label="Table pagination"
    >
        <p class="text-slate-600">
            Showing <span class="font-semibold tabular-nums">{{ $paginator->firstItem() ?? 0 }}</span> to
            <span class="font-semibold tabular-nums">{{ $paginator->lastItem() ?? 0 }}</span> of
            <span class="font-semibold tabular-nums">{{ $paginator->total() }}</span> records
        </p>
        @if ($paginator->hasPages())
            <div class="flex items-center gap-2">
                @if ($paginator->onFirstPage())
                    <span class="rounded-lg border border-slate-200 px-3 py-2 text-slate-400" aria-disabled="true"
                        >Previous</span>
                @else
                    <a
                        href="{{ $paginator->previousPageUrl() }}"
                        rel="prev"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-slate-700 hover:bg-slate-50"
                    >Previous</a>
                @endif
                <span class="text-slate-600">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
                @if ($paginator->hasMorePages())
                    <a
                        href="{{ $paginator->nextPageUrl() }}"
                        rel="next"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-slate-700 hover:bg-slate-50"
                    >Next</a>
                @else
                    <span class="rounded-lg border border-slate-200 px-3 py-2 text-slate-400" aria-disabled="true"
                        >Next</span>
                @endif
            </div>
        @else
            <span class="text-slate-500">Page 1 of 1</span>
        @endif
    </nav>
@endif
