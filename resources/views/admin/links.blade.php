@extends('layout')
@section('title', 'Короткие ссылки')
@section('body')
    @include('partials.poll-tabs')
    <header class="page-heading"><h1>Короткие ссылки</h1></header>
    @if($availability)
        <div class="notice">
            <span>{{ $availability }}</span>
            @can('manage-polls')
                @if($poll->status !== 'published' && !$poll->ends_at?->lte(now()) && $links->isNotEmpty())
                    <form action="{{ route('polls.publish', $poll) }}" method="post">
                        @csrf
                        <input type="hidden" name="return_to" value="links">
                        <button class="button">Опубликовать опрос</button>
                    </form>
                @endif
                @if($poll->starts_at?->isFuture() || $poll->ends_at?->lte(now()))
                    <a href="{{ route('polls.edit', $poll) }}">Изменить период</a>
                @endif
            @endcan
        </div>
    @endif
    @can('manage-polls')
        <form class="card filters" action="{{ route('links.store', $poll) }}" method="post">
            @csrf
            <label class="grow">Название<input name="title" required maxlength="64" placeholder="Например, рассылка в Telegram" value="{{ old('title') }}"></label>
            <label>Лимит прохождений<input name="submission_limit" type="number" min="1" value="{{ old('submission_limit') }}"></label>
            <label>Действует до (Калининград)<input name="expires_at" type="datetime-local" value="{{ old('expires_at') }}"></label>
            @if($poll->status !== 'published' && !$poll->ends_at?->lte(now()))
                <button class="button" name="publish" value="1">Опубликовать и создать ссылку</button>
                <button class="button secondary">Подготовить ссылку без публикации</button>
            @else
                <button class="button">Создать ссылку</button>
            @endif
        </form>
    @endcan
    <div class="card table-wrap">
        <table>
            <thead><tr><th>Ссылка</th><th>Переходы</th><th>Прохождения</th><th>Конверсия</th><th>Остаток</th><th>Статус</th>@can('manage-polls')<th>Действия</th>@endcan</tr></thead>
            <tbody>
                @forelse($links as $link)
                    @php($url = \App\Services\ShortLinks::publicUrl($link))
                    <tr>
                        <td><strong>{{ $link->title }}</strong><br>@if(!$availability && \App\Services\ShortLinks::status($link) === 'активна')
                            <a class="break" target="_blank" rel="noopener noreferrer" href="{{ $url }}">{{ $url }}</a>
                        @else
                            <span class="muted break">{{ $url }}</span>
                        @endif</td>
                        <td>{{ $link->visits_count }}</td><td>{{ $link->responses_count }}</td>
                        <td>{{ $link->visits_count ? number_format(100 * $link->responses_count / $link->visits_count, 1, ',', ' ').' %' : '—' }}</td>
                        <td>{{ $link->submission_limit === null ? 'Без лимита' : max(0, $link->submission_limit - $link->responses_count) }}</td>
                        <td><span class="tag">{{ \App\Services\ShortLinks::status($link) }}</span></td>
                        @can('manage-polls')
                            <td><div class="inline">
                                <form method="post" action="{{ route('links.toggle', [$poll, $link]) }}">@csrf<button class="quiet">{{ $link->active ? 'Деактивировать' : 'Активировать' }}</button></form>
                                <form method="post" action="{{ route('links.destroy', [$poll, $link]) }}" data-confirm="Удалить ссылку?">@csrf @method('DELETE')<button class="quiet danger-text">Удалить</button></form>
                            </div></td>
                        @endcan
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">Коротких ссылок пока нет.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
