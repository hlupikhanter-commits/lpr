<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PollRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $definition = $this->input('definition');
        if (is_string($definition)) {
            $questions = json_decode($definition, true);
            if (is_array($questions)) {
                array_walk_recursive($questions, function (&$value) {
                    if (is_string($value)) {
                        $value = trim($value);
                        $value = $value === '' ? null : $value;
                    }
                });
            }
            $this->merge(['questions' => $questions, 'definition' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', Rule::when($this->filled('starts_at'), 'after:starts_at')],
            'questions' => ['required', 'array', 'list', 'min:1'],
            'questions.*' => ['required', 'array:id,type,text,required,options,min_choices,max_choices,scale_max'],
            'questions.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'questions.*.type' => ['required', Rule::in(['single', 'multiple', 'scale', 'text'])],
            'questions.*.text' => ['required', 'string', 'min:3', 'max:255'],
            'questions.*.required' => ['sometimes', 'required', 'boolean'],
            'questions.*.options.*' => ['required', 'array:id,text'],
            'questions.*.options.*.id' => ['nullable', 'integer', 'min:1'],
            'questions.*.options.*.text' => ['required', 'string', 'max:128'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $isType = static fn (array $types) => static fn (Fluent $data, mixed $question) =>
            $question instanceof Fluent && in_array($question->type, $types, true);

        $validator->sometimes('questions.*.options', ['required', 'array', 'list', 'min:2', 'max:6'], $isType(['single', 'multiple']));
        $validator->sometimes('questions.*.options', ['prohibited'], $isType(['text', 'scale']));
        $validator->sometimes('questions.*.min_choices', ['required', 'integer', 'min:1', 'max:6'], $isType(['multiple']));
        $validator->sometimes('questions.*.max_choices', ['required', 'integer', 'min:1', 'max:6'], $isType(['multiple']));
        $validator->sometimes('questions.*.scale_max', ['required', 'integer', Rule::in([5, 10])], $isType(['scale']));

        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('questions') as $index => $question) {
                $path = "questions.$index";
                $labels = [];
                $ids = [];
                $options = $question['options'] ?? [];
                foreach ($options as $optionIndex => $option) {
                    $label = mb_strtolower(trim($option['text']));
                    if (isset($labels[$label])) {
                        $validator->errors()->add("$path.options.$optionIndex.text", 'Вариант уже есть в этом вопросе.');
                    }
                    $labels[$label] = true;
                    if (isset($option['id'])) {
                        $id = $option['id'];
                        if (isset($ids[$id])) {
                            $validator->errors()->add("$path.options.$optionIndex.text", 'Вариант указан дважды.');
                        }
                        $ids[$id] = true;
                    }
                }
                if ($question['type'] === 'multiple' &&
                    ($question['min_choices'] > $question['max_choices'] || $question['max_choices'] > count($options))) {
                    $validator->errors()->add("$path.max_choices", 'Должно выполняться: минимум ≤ максимум ≤ число вариантов.');
                }
            }
        });
    }
}
