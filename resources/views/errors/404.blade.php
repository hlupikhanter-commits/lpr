@extends('layout')
@section('title', 'Статус запроса')
@section('body')
    <section class="card message-card">
        <p class="tag">{{ $exception->getStatusCode() }}</p>
        <h1>{{ $exception->getMessage() && in_array($exception->getStatusCode(), [403, 410]) && request()->routeIs('public.*') ? $exception->getMessage() : match($exception->getStatusCode()) {
            403 => 'Доступ запрещён', 404 => 'Страница не найдена', 410 => 'Опрос больше не доступен',
            419 => 'Срок действия формы истёк', 429 => 'Слишком много запросов',
            default => 'Не удалось выполнить запрос',
        } }}</h1>
        @if($exception->getStatusCode() === 419)<p>Откройте страницу заново и повторите действие.</p>@endif
    </section>
@endsection
