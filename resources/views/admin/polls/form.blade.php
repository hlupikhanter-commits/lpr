@extends('layout')
@php($editing = $poll->exists)
@php($draft = !$editing || $poll->status === 'draft')
@php($hasResponses = $editing && $poll->responses_count > 0)
@section('title', $editing ? 'Редактирование опроса' : 'Новый опрос')
@section('body')
    <div class="breadcrumbs"><a href="{{ route('polls.index') }}">Опросы</a><span>/</span><span>{{ $editing ? 'Редактирование' : 'Новый опрос' }}</span></div>
    <header class="page-heading">
        <div>
            <h1>{{ $editing ? 'Редактирование опроса' : 'Новый опрос' }}</h1>
            @unless($draft)
                <p class="muted">{{ $hasResponses ? 'У опроса есть ответы: доступны название, описание, период и тексты.' : 'Типы вопросов, обязательность и состав вариантов зафиксированы.' }}</p>
            @endunless
        </div>
    </header>
    <form method="post" action="{{ $editing ? route('polls.update', $poll) : route('polls.store') }}" data-poll-editor>
        @csrf @if($editing) @method('PUT') @endif
        <section class="card fields">
            <label>Заголовок<input name="title" maxlength="255" minlength="3" required value="{{ old('title', $poll->title) }}">@error('title')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label>Описание<textarea name="description" required maxlength="2000" rows="4">{{ old('description', $poll->description) }}</textarea>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
            <div class="form-grid">
                <label>Категория
                    <select name="{{ $hasResponses ? '' : 'category_id' }}" required @disabled($hasResponses)>
                        <option value="">Выберите категорию</option>
                        @foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $poll->category_id) == $category->id)>{{ $category->title }}</option>@endforeach
                    </select>
                    @if($hasResponses)<input type="hidden" name="category_id" value="{{ $poll->category_id }}">@endif
                    @error('category_id')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label>Начало (Калининград)
                    <input name="starts_at" type="datetime-local" value="{{ old('starts_at', \App\Support\PollTime::show($poll->starts_at, 'Y-m-d\TH:i')) }}">
                    @error('starts_at')<span class="field-error">{{ $message }}</span>@enderror
                </label>
                <label>Окончание (Калининград)
                    <input name="ends_at" type="datetime-local" value="{{ old('ends_at', \App\Support\PollTime::show($poll->ends_at, 'Y-m-d\TH:i')) }}">
                    @error('ends_at')<span class="field-error">{{ $message }}</span>@enderror
                </label>
            </div>
        </section>

        <div class="section-heading"><h2>Вопросы</h2>
            @if($draft)<button class="button secondary" type="button" data-add-question>+ Добавить вопрос</button>@endif
        </div>
        @error('questions')<p class="field-error">{{ $message }}</p>@enderror
        <div class="cards" data-questions></div>
        <noscript><p class="notice error">Для редактора вопросов требуется JavaScript.</p></noscript>
        <div class="inline bottom-actions"><button class="button" data-save-poll disabled>Сохранить опрос</button>
            <a class="button secondary" href="{{ $editing ? route('polls.show', $poll) : route('polls.index') }}">Отмена</a>
        </div>

        <script type="application/json" data-editor-state>{!! json_encode([
            'questions' => old('questions', $questions),
            'errors' => $errors->getMessages(),
            'draft' => $draft,
            'reorder' => !$hasResponses,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
        <template data-question-template>
            <section class="card fields">
                <div class="section-heading">
                    <h3 data-number></h3>
                    <div class="inline" data-question-actions>
                        <button class="quiet" type="button" data-move="-1" aria-label="Поднять вопрос">↑</button>
                        <button class="quiet" type="button" data-move="1" aria-label="Опустить вопрос">↓</button>
                        <button class="quiet danger-text" type="button" data-remove-question>Удалить вопрос</button>
                    </div>
                </div>
                <label>Текст вопроса<input data-field="text" required minlength="3" maxlength="255"><span data-error="text" class="field-error"></span></label>
                <div class="form-grid">
                    <label>Тип вопроса
                        <select data-field="type">
                            <option value="single">Один вариант</option>
                            <option value="multiple">Несколько вариантов</option>
                            <option value="scale">Шкала</option>
                            <option value="text">Свободный ответ</option>
                        </select>
                        <span data-error="type" class="field-error"></span>
                    </label>
                    <label data-multiple>Минимум ответов<input type="number" data-field="min_choices" min="1" max="6"><span data-error="min_choices" class="field-error"></span></label>
                    <label data-multiple>Максимум ответов<input type="number" data-field="max_choices" min="1" max="6"><span data-error="max_choices" class="field-error"></span></label>
                    <label data-scale>Верхняя граница<select data-field="scale_max"><option>5</option><option>10</option></select><span data-error="scale_max" class="field-error"></span></label>
                </div>
                <label class="check"><input type="checkbox" data-field="required">Обязательный вопрос</label>
                <span data-error="required" class="field-error"></span>
                <div data-option-box class="fields">
                    <h4>Варианты ответа</h4>
                    <div data-error="options" class="field-error"></div>
                    <div data-options class="fields"></div>
                    <button class="button secondary" type="button" data-add-option>+ Добавить вариант</button>
                </div>
            </section>
        </template>
        <template data-option-template>
            <div class="option-row">
                <label><span data-option-label></span><input data-option-text maxlength="128" required><span class="field-error" data-option-error></span></label>
                <button class="quiet danger-text" type="button" data-remove-option>Удалить</button>
            </div>
        </template>
    </form>
@endsection
