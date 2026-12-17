@extends('layout')
@section('title', $poll->title)
@section('body')
    @include('partials.poll-tabs')
    <header class="page-heading">
        <div><h1>{{ $poll->title }}</h1><div class="inline">@include('partials.status') <span class="muted">{{ $poll->category->title }}</span></div></div>
        @can('manage-polls')
            @unless($poll->trashed())
                <a class="button" href="{{ route('polls.edit', $poll) }}">Редактировать</a>
            @endunless
        @endcan
    </header>
    <section class="card info">
        <p class="preserve">{{ $poll->description }}</p>
        <dl class="facts">
            <div><dt>Начало</dt><dd>{{ \App\Support\PollTime::show($poll->starts_at) ?: '—' }}</dd></div>
            <div><dt>Окончание</dt><dd>{{ \App\Support\PollTime::show($poll->ends_at) ?: '—' }}</dd></div>
            <div><dt>Прохождения</dt><dd>{{ $poll->responses_count }}</dd></div>
        </dl>
        @can('manage-polls')
            @unless($poll->trashed())
                <div class="inline divider">
                    @if($poll->status === 'published')
                        <form method="post" action="{{ route('polls.close', $poll) }}">@csrf<button class="button secondary">Закрыть</button></form>
                    @elseif($poll->status === 'draft' || $poll->ends_at === null || $poll->ends_at->isFuture())
                        <form method="post" action="{{ route('polls.publish', $poll) }}">@csrf<button class="button secondary">Опубликовать</button></form>
                    @endif
                    <form method="post" action="{{ route('polls.copy', $poll) }}">@csrf<button class="button secondary">Копировать</button></form>
                    <form method="post" action="{{ route('polls.destroy', $poll) }}" data-confirm="Удалить опрос?">@csrf @method('DELETE')<button class="button danger">Удалить</button></form>
                </div>
            @endunless
        @endcan
    </section>
    <h2>Вопросы</h2>
    <ol class="cards question-overview">
        @foreach($poll->questions as $question)
            <li class="card">
                <strong>{{ $question->text }}{{ $question->required ? ' *' : '' }}</strong>
                <p class="muted">{{ ['single'=>'Один вариант','multiple'=>'Несколько вариантов','scale'=>'Шкала','text'=>'Свободный ответ'][$question->type] }}</p>
                @if($question->options->isNotEmpty())<ul>@foreach($question->options as $option)<li>{{ $option->text }}</li>@endforeach</ul>@endif
                @if($question->type === 'scale')<p>1–{{ $question->scale_max }}</p>@endif
                @if($question->type === 'multiple')<p>Выберите от {{ $question->min_choices }} до {{ $question->max_choices }} вариантов.</p>@endif
            </li>
        @endforeach
    </ol>
@endsection
