@extends('layout')
@section('title', 'Категории')
@section('body')
    <header class="page-heading"><h1>Категории</h1></header>
    <form class="card filters" method="post" action="{{ route('categories.store') }}">
        @csrf
        <label class="grow">Название новой категории<input name="title" maxlength="255" minlength="3" required value="{{ old('_method') ? '' : old('title') }}"></label>
        <button class="button">Создать</button>
    </form>
    <div class="card table-wrap">
        <table><thead><tr><th>Категория</th><th class="numeric">Активные и закрытые опросы, включая черновики</th><th>Действия</th></tr></thead>
        <tbody>
            @forelse($categories as $category)
                <tr>
                    <td>
                        <form id="category-{{ $category->id }}" method="post" action="{{ route('categories.update', $category) }}">
                            @csrf @method('PUT') <input type="hidden" name="editing_id" value="{{ $category->id }}">
                            <input aria-label="Название категории {{ $category->title }}" name="title" required minlength="3" maxlength="255" value="{{ (int) old('editing_id') === $category->id ? old('title') : $category->title }}">
                        </form>
                    </td>
                    <td class="numeric">{{ $category->polls_count }}</td>
                    <td><div class="inline">
                        <button class="button secondary" form="category-{{ $category->id }}">Сохранить</button>
                        <form method="post" action="{{ route('categories.destroy', $category) }}" data-confirm="Удалить категорию?">
                            @csrf @method('DELETE') <button class="button danger">Удалить</button>
                        </form>
                    </div></td>
                </tr>
            @empty<tr><td colspan="3" class="empty">Категорий пока нет.</td></tr>@endforelse
        </tbody></table>
    </div>
@endsection
