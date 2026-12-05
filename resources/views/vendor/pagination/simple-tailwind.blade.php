@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="bdes-pagination flex gap-2 items-center justify-between">

        @if ($paginator->onFirstPage())
            <span class="bdes-page-btn bdes-page-disabled inline-flex items-center px-4 py-2 text-sm font-medium text-black bg-[#F5F5F0] border border-black opacity-60 cursor-not-allowed leading-5 rounded-md">
                {!! __('pagination.previous') !!}
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="bdes-page-btn inline-flex items-center px-4 py-2 text-sm font-medium text-black bg-[#F5F5F0] border border-black leading-5 rounded-md hover:bg-[#EAE8E1] focus:outline-none focus:ring-1 focus:ring-black active:bg-[#E2E0D8] transition ease-in-out duration-150">
                {!! __('pagination.previous') !!}
            </a>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="bdes-page-btn inline-flex items-center px-4 py-2 text-sm font-medium text-black bg-[#F5F5F0] border border-black leading-5 rounded-md hover:bg-[#EAE8E1] focus:outline-none focus:ring-1 focus:ring-black active:bg-[#E2E0D8] transition ease-in-out duration-150">
                {!! __('pagination.next') !!}
            </a>
        @else
            <span class="bdes-page-btn bdes-page-disabled inline-flex items-center px-4 py-2 text-sm font-medium text-black bg-[#F5F5F0] border border-black opacity-60 cursor-not-allowed leading-5 rounded-md">
                {!! __('pagination.next') !!}
            </span>
        @endif

    </nav>
@endif
