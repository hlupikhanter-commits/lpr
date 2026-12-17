<?php

namespace App\Http\Requests;

use App\Models\Poll;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SubmissionRequest extends FormRequest
{
    public function validateAnswers(Poll $poll): array
    {
        $keys = $poll->questions->pluck('id')->all();
        $rules = [
            'form_token' => ['required', 'string', 'size:64'],
            'answers' => ['nullable', 'array:'.implode(',', $keys)],
        ];
        foreach ($poll->questions as $question) {
            $key = 'answers.'.$question->id;
            $presence = $question->required ? 'required' : 'nullable';
            $allowed = $question->options->modelKeys();
            $rules[$key] = match ($question->type) {
                'single' => [$presence, 'integer', Rule::in($allowed)],
                'multiple' => [$presence, 'array', 'list', 'min:'.$question->min_choices, 'max:'.$question->max_choices],
                'scale' => [$presence, 'integer', 'min:1', 'max:'.$question->scale_max],
                'text' => [$presence, 'string', 'max:500'],
            };
            if ($question->type === 'multiple') {
                $rules[$key.'.*'] = ['required', 'integer', 'distinct', Rule::in($allowed)];
            }
        }

        return Validator::make($this->all(), $rules, [
            'answers.array' => 'Отправлены данные неизвестного вопроса.',
            'answers.*.required' => 'Ответьте на этот вопрос.',
            'answers.*.in' => 'Выберите вариант этого вопроса.',
            'answers.*.*.in' => 'Выберите варианты этого вопроса.',
            'answers.*.*.distinct' => 'Каждый вариант можно выбрать один раз.',
        ])->validate()['answers'] ?? [];
    }
}
