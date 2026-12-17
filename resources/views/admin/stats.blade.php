@extends('layout')
@section('title', 'Статистика')
@php
    $answerWord = static fn (int $n) => ($n % 100 >= 11 && $n % 100 <= 14) ? 'ответов' :
        match ($n % 10) { 1 => 'ответ', 2, 3, 4 => 'ответа', default => 'ответов' };
@endphp
@section('body')
    @include('partials.poll-tabs')
    <header class="page-heading">
        <div><h1>Статистика</h1><p class="muted">Прохождений: {{ $stats['poll']['responses_count'] }}</p></div>
    </header>
    <form class="card fields" method="get" data-segment-form>
        <div class="filters plain">
            @include('partials.link-filter')
            @include('partials.dates')
        </div>
        <div class="form-grid">
            <label>Вопрос для сегментации
                <select name="question_id" data-segment-question>
                    <option value="">Все респонденты</option>
                    @foreach($poll->questions->whereIn('type', ['single','multiple']) as $question)
                        <option value="{{ $question->id }}" @selected(($filters['question_id'] ?? '') == $question->id)>{{ $question->text }}</option>
                    @endforeach
                </select>
            </label>
            <label>Выбранный вариант
                <select name="option_id" data-segment-option>
                    <option value="">Выберите вариант</option>
                    @foreach($poll->questions->whereIn('type', ['single','multiple']) as $question)
                        <optgroup label="{{ $question->text }}" data-question="{{ $question->id }}">
                            @foreach($question->options as $option)
                                <option value="{{ $option->id }}" @selected(($filters['option_id'] ?? '') == $option->id)>{{ $option->text }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="inline"><button class="button secondary">Применить</button>@if($filters)<a class="quiet" href="{{ url()->current() }}">Сбросить</a>@endif</div>
    </form>
    <div class="cards">
        @forelse($stats['questions'] as $question)
            <article class="card info">
                <div class="section-heading">
                    <h2>{{ $loop->iteration }}. {{ $question['text'] }}</h2>
                    <span class="tag">{{ $question['answered'] }} {{ $answerWord($question['answered']) }}</span>
                </div>
                @if(array_key_exists('skipped', $question))<p class="muted">Пропущено: {{ $question['skipped'] }}</p>@endif
                @if(isset($question['options']))
                    <ul class="bars">
                        @foreach($question['options'] as $option)
                            <li>
                                <div><span>{{ $option['text'] }}</span><span>{{ $option['count'] }} {{ $answerWord($option['count']) }} · {{ str_replace('.', ',', (string) $option['percent']) }} %</span></div>
                                <progress aria-label="{{ $option['text'] }}" max="100" value="{{ $option['percent'] }}"></progress>
                            </li>
                        @endforeach
                    </ul>
                    @if($question['type'] === 'multiple') <p class="muted">Проценты рассчитаны от числа ответивших на вопрос. Сумма может превышать 100 %.</p> @endif
                @elseif($question['type'] === 'scale')
                    <dl class="facts">
                        <div><dt>Среднее</dt><dd>{{ $question['average'] === null ? '—' : number_format($question['average'], 2, ',', ' ') }}</dd></div>
                        <div><dt>Медиана</dt><dd>{{ $question['median'] === null ? '—' : str_replace('.', ',', (string) $question['median']) }}</dd></div>
                    </dl>
                    <ul class="bars">
                        @foreach($question['distribution'] as $value => $count)
                            <li><div><span>Оценка {{ $value }}</span><span>{{ $count }} {{ $answerWord($count) }}</span></div>
                                <progress aria-label="Оценка {{ $value }}" max="{{ max(1, $question['answered']) }}" value="{{ $count }}"></progress>
                            </li>
                        @endforeach
                    </ul>
                @else
                    @if($question['latest'])
                        <h3>Последние ответы</h3><ul class="text-responses">@foreach($question['latest'] as $text)<li class="preserve">{{ $text }}</li>@endforeach</ul>
                    @else
                        <p class="muted">Текстовых ответов пока нет.</p>
                    @endif
                @endif
            </article>
        @empty<div class="card empty">В опросе нет вопросов.</div>@endforelse
    </div>
@endsection
