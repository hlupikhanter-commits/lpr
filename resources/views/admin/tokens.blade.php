@extends('layout')
@section('title', 'API-токены')
@section('body')
    <header class="page-heading"><h1>API-токены</h1></header>
    @if(session('issued_token'))
        <div class="notice" role="status">
            <label>Скопируйте токен сейчас. После обновления страницы он будет скрыт.
                <input type="text" readonly value="{{ session('issued_token') }}" spellcheck="false">
            </label>
        </div>
    @endif
    <form class="card filters" method="post" action="{{ route('tokens.store') }}">
        @csrf <label class="grow">Название токена<input name="title" maxlength="64" required value="{{ old('title') }}"></label>
        <button class="button">Создать токен</button>
    </form>
    <div class="card table-wrap">
        <table><thead><tr><th>Название</th><th>Дата создания</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
            @forelse($tokens as $token)
                <tr><td><strong>{{ $token->title }}</strong></td><td>{{ \App\Support\PollTime::show($token->created_at) }}</td>
                    <td><span class="tag {{ $token->revoked_at ? 'closed' : 'published' }}">{{ $token->revoked_at ? 'Отозван' : 'Действует' }}</span></td>
                    <td>@unless($token->revoked_at)<form method="post" action="{{ route('tokens.revoke', $token) }}" data-confirm="Отозвать токен?">@csrf<button class="button danger">Отозвать</button></form>@endunless</td></tr>
            @empty<tr><td colspan="4" class="empty">Токенов пока нет.</td></tr>@endforelse
        </tbody></table>
    </div>
    @include('partials.page', ['items' => $tokens])
@endsection
