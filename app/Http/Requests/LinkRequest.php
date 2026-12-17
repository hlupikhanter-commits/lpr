<?php

namespace App\Http\Requests;

use App\Support\PollTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LinkRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:64'],
            'submission_limit' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $validator->errors()->has('expires_at') && $this->filled('expires_at') &&
                ! PollTime::local($this->input('expires_at'))->isFuture()) {
                $validator->errors()->add('expires_at', 'Срок действия должен быть в будущем.');
            }
        });
    }
}
