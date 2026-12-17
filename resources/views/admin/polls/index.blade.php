@extends('layout')
@section('title', $trash ? 'Удалённые опросы' : 'Опросы')
@section('body')
    <header class="page-heading">
        <div><h1>{{ $trash ? 'Удалённые опросы' : 'Опросы' }}</h1><p class="muted">Найдено: {{ $polls->total() }}</p></div>
        @can('manage-polls')
            @unless($trash)<a class="button" href="{{ route('polls.create') }}">+ Создать опрос</a>@endunless
        @endcan
    </header>
    <form class="card filters" method="get">
        <label class="grow">Поиск<input name="q" placeholder="Заголовок опроса" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Категория
            <select name="category_id"><option value="">Все категории</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->title }}</option>
                @endforeach
            </select>
        </label>
        <label>Статус
            <select name="status"><option value="">Все статусы</option>
                @foreach(['draft'=>'Черновик','published'=>'Опубликован','closed'=>'Закрыт'] as $value=>$label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Сортировка
            <select name="sort">
                @foreach(['recent'=>'Сначала новые','oldest'=>'Сначала старые','most'=>'Больше ответов','fewest'=>'Меньше ответов'] as $value=>$label)
                    <option value="{{ $value }}" @selected(($filters['sort'] ?? 'recent') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button secondary">Применить</button>
        @if($filters)<a class="quiet" href="{{ url()->current() }}">Сбросить</a>@endif
    </form>
    <div class="card table-wrap">
        <table>
            <thead><tr><th>Опрос</th><th>Категория</th><th>Статус</th><th class="numeric">Ответы</th><th>Создан</th></tr></thead>
            <tbody>
            @forelse($polls as $poll)
                <tr>
                    <td><a class="table-title" href="{{ route('polls.show', $poll) }}">{{ $poll->title }}</a></td>
                    <td>{{ $poll->category->title }}</td>
                    <td>@include('partials.status')</td>
                    <td class="numeric">{{ $poll->responses_count }}</td>
                    <td>{{ \App\Support\PollTime::show($poll->created_at, 'd.m.Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">Опросов не найдено.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.page', ['items' => $polls])
@endsection
