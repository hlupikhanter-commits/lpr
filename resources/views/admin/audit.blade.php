@extends('layout')
@section('title', 'Журнал действий')
@section('body')
    <header class="page-heading"><h1>Журнал действий</h1></header>
    <form class="card filters" method="get">
        <label>Пользователь<select name="user_id"><option value="">Все пользователи</option>
            @foreach($users as $user)<option value="{{ $user->id }}" @selected(($filters['user_id'] ?? '') == $user->id)>{{ $user->login }}</option>@endforeach
        </select></label>
        <label>Сущность<select name="entity"><option value="">Все сущности</option>
            @foreach($entities as $entity)<option value="{{ $entity }}" @selected(($filters['entity'] ?? '') === $entity)>{{ $entity }}</option>@endforeach
        </select></label>
        @include('partials.dates')
        <button class="button secondary">Применить</button>@if($filters)<a class="quiet" href="{{ url()->current() }}">Сбросить</a>@endif
    </form>
    <div class="card table-wrap">
        <table><thead><tr><th>Время</th><th>Пользователь</th><th>IP</th><th>Действие</th><th>Сущность</th><th>Изменения</th></tr></thead><tbody>
            @forelse($entries as $entry)
                <tr>
                    <td>{{ \App\Support\PollTime::show($entry->occurred_at) }}</td>
                    <td>{{ $entry->user->login }}</td><td>{{ $entry->ip }}</td><td>{{ $entry->action }}</td>
                    <td>{{ $entry->entity }} #{{ $entry->entity_id }}</td>
                    <td><details><summary>Показать</summary>
                        <p>Было</p><pre>{{ json_encode((object) $entry->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        <p>Стало</p><pre>{{ json_encode((object) $entry->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </details></td>
                </tr>
            @empty<tr><td colspan="6" class="empty">Записей пока нет.</td></tr>@endforelse
        </tbody></table>
    </div>
    @include('partials.page', ['items' => $entries])
@endsection
