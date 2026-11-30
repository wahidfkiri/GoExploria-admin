@if ($paginator->hasPages())
    <nav class="gx-pagination" aria-label="Pagination">
        @if ($paginator->onFirstPage())
            <span class="disabled" aria-hidden="true"><i class="fas fa-chevron-left"></i></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Page précédente"><i class="fas fa-chevron-left"></i></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="disabled">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="active" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Page suivante"><i class="fas fa-chevron-right"></i></a>
        @else
            <span class="disabled" aria-hidden="true"><i class="fas fa-chevron-right"></i></span>
        @endif
    </nav>
@endif
