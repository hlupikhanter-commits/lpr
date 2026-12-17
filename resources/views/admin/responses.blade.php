@extends('layout')
@section('title', 'Ответы')
@section('body')
    @include('partials.poll-tabs')
    <header class="page-heading">
        <div><h1>Ответы</h1><p class="muted">Найдено: {{ $responses->total() }}</p></div>
        <a class="button secondary" href="{{ route('responses.export', ['poll' => $poll] + $filters) }}">Скачать CSV</a>
    </header>
    <form class="card filters" method="get">
        @include('partials.link-filter')
        @include('partials.dates')
        <label class="check"><input type="checkbox" name="suspicious" value="1" @checked(!empty($filters['suspicious']))> Только подозрительные</label>
        <button class="button secondary">Применить</button>
        @if($filters)<a class="quiet" href="{{ url()->current() }}">Сбросить</a>@endif
    </form>
    <div class="cards">
        @forelse($responses as $response)
            <article class="card info">
                <div class="section-heading">
                    <div class="inline">
                        <h2>{{ \App\Support\PollTime::show($response->submitted_at) }}</h2>
                        @if($response->suspicious)<span class="tag closed">Подозрительное</span>@endif
                        @if($response->excluded)<span class="tag closed">Исключено</span>@endif
                    </div>
                    @can('manage-polls')
                        @unless($poll->trashed())
                            <form method="post" action="{{ route('responses.exclude', [$poll, $response]) }}">@csrf<button class="button secondary">{{ $response->excluded ? 'Снять отметку' : 'Исключить' }}</button></form>
                        @endunless
                    @endcan
                </div>
                <dl class="facts">
                    <div><dt>Короткая ссылка</dt><dd>{{ $response->link->title }} · {{ $response->link->code }}{{ $response->link->trashed() ? ' (удалена)' : '' }}</dd></div>
                    <div><dt>IP</dt><dd>{{ $response->ip }}</dd></div>
                    <div><dt>Длительность</dt><dd>{{ \App\Services\ResponseExport::duration($response) }}</dd></div>
                    <div><dt>User-Agent</dt><dd class="break">{{ $response->user_agent ?: '—' }}</dd></div>
                </dl>
                <details class="divider">
                    <summary>Показать ответы</summary>
                    <dl class="answer-list">
                        @foreach($response->answers as $answer)
                            <div><dt>{{ $answer->position }}. {{ $answer->question_text }}</dt>
                                <dd class="preserve">{{ \App\Services\ResponseExport::value($answer) !== '' ? \App\Services\ResponseExport::value($answer) : 'Пропущен' }}</dd></div>
                        @endforeach
                    </dl>
                </details>
            </article>
        @empty
            <div class="card empty">Подходящих ответов пока нет.</div>
        @endforelse
    </div>
    @include('partials.page', ['items' => $responses])
@endsection
