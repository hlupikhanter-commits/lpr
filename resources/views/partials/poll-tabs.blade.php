<div class="breadcrumbs"><a href="{{ route($poll->trashed() ? 'polls.trash' : 'polls.index') }}">{{ $poll->trashed() ? 'Удалённые' : 'Опросы' }}</a><span>/</span><span>{{ $poll->title }}</span></div>
<nav class="tabs" aria-label="Разделы опроса">
    <a @class(['selected' => request()->routeIs('polls.show')]) href="{{ route('polls.show', $poll) }}">Описание</a>
    @unless($poll->trashed()) <a @class(['selected' => request()->routeIs('links.*')]) href="{{ route('links.index', $poll) }}">Короткие ссылки</a> @endunless
    <a @class(['selected' => request()->routeIs('responses.*')]) href="{{ route('responses.index', $poll) }}">Ответы</a>
    <a @class(['selected' => request()->routeIs('polls.stats')]) href="{{ route('polls.stats', $poll) }}">Статистика</a>
</nav>
