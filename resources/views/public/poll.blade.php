@extends('layout')
@section('title', $poll->title)
@section('body')
    <header class="public-heading">
        <p><span class="tag">{{ $poll->category->title }}</span></p>
        <h1>{{ $poll->title }}</h1>
        <p class="preserve">{{ $poll->description }}</p>
        <p class="muted">* Обязательный вопрос</p>
    </header>
    <form method="post" action="{{ route('public.submit', $link->code) }}" class="cards" data-public-poll>
        @csrf <input type="hidden" name="form_token" value="{{ $token }}">
        @foreach($poll->questions->sortBy(fn ($question) => $snapshot[$question->id]['position']) as $question)
            @php($key = 'answers.'.$question->id)
            @php($name = 'answers['.$question->id.']')
            @php($labels = $snapshot[$question->id])
            @php($value = old($key))
            <fieldset class="card poll-question" data-public-question data-required="{{ (int) $question->required }}" data-kind="{{ $question->type }}" data-min="{{ $question->min_choices ?? 1 }}">
                <legend><span>{{ $labels['position'] }}.</span> {{ $labels['text'] }} @if($question->required)<span class="required-mark">*</span>@endif</legend>
                @if($question->type === 'single' || $question->type === 'multiple')
                    @if($question->type === 'multiple')<p class="muted">Выберите от {{ $question->min_choices }} до {{ $question->max_choices }} вариантов.</p>@endif
                    <div class="choice-list">
                        @foreach($question->options as $option)
                            <label class="choice">
                                @if($question->type === 'multiple')
                                    <input name="{{ $name }}[]" type="checkbox" value="{{ $option->id }}" @checked(in_array($option->id, (array) $value))>
                                @else
                                    <input name="{{ $name }}" type="radio" value="{{ $option->id }}" @required($question->required) @checked(is_scalar($value) && $value == $option->id)>
                                @endif
                                {{ $labels['options'][$option->id]['text'] }}
                            </label>
                        @endforeach
                    </div>
                @elseif($question->type === 'scale')
                    <div class="scale">
                        @for($number = 1; $number <= $question->scale_max; $number++)
                            <label class="choice"><input name="{{ $name }}" type="radio" value="{{ $number }}" @required($question->required) @checked(is_scalar($value) && $value == $number)> {{ $number }}</label>
                        @endfor
                    </div>
                @else
                    <textarea aria-label="{{ $labels['text'] }}" name="{{ $name }}" rows="4" maxlength="500" @required($question->required)>{{ is_string($value) ? $value : '' }}</textarea>
                    <small class="muted">До 500 символов</small>
                @endif
                @error($key)<p class="field-error">{{ $message }}</p>@enderror
                @foreach($errors->get($key.'.*') as $messages)
                    @foreach($messages as $message)<p class="field-error">{{ $message }}</p>@endforeach
                @endforeach
            </fieldset>
        @endforeach
        <div><button class="button" data-submit-poll>Завершить опрос</button></div>
    </form>
@endsection
