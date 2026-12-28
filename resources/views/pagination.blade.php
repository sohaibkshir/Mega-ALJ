@if ($paginator->hasPages())
    <nav class="pagination" role="navigation" aria-label="التنقل بين الصفحات">
        @if ($paginator->onFirstPage())
            <span class="disabled" aria-disabled="true">السابق</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">السابق</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="disabled" aria-disabled="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="current num" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="num" href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">التالي</a>
        @else
            <span class="disabled" aria-disabled="true">التالي</span>
        @endif

        <span class="pagination-summary">
            عرض <span class="num">{{ $paginator->firstItem() }}</span>–<span class="num">{{ $paginator->lastItem() }}</span> من <span class="num">{{ $paginator->total() }}</span>
        </span>
    </nav>
@endif
