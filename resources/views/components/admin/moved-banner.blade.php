@php
    $movedToUrl = \App\Support\SiteMove::urlFor(request());
@endphp

@if ($movedToUrl)
    <div class="shrink-0 border-b border-amber-300 bg-amber-100 px-4 py-2 text-sm text-amber-950 sm:px-6 lg:px-8" role="status">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <p>
                <i class="fas fa-truck-moving mr-2"></i>
                <span class="font-semibold">This site is moving to {{ \App\Support\SiteMove::destinationHost() }}.</span>
                Your login works there too. Please start using it and update your bookmarks.
            </p>
            <a href="{{ $movedToUrl }}" class="inline-flex shrink-0 items-center rounded-md bg-amber-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-950">
                Open this page there<i class="fas fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>
@endif
