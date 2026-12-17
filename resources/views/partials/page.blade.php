@if($items->hasPages())
    <nav class="pagination" aria-label="Страницы">
        @if($items->previousPageUrl())<a class="button secondary" href="{{ $items->previousPageUrl() }}">Назад</a>@endif
        <span>{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
        @if($items->nextPageUrl())<a class="button secondary" href="{{ $items->nextPageUrl() }}">Далее</a>@endif
    </nav>
@endif
