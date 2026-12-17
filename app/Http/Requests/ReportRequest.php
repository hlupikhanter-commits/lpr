<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    public function rules(): array
    {
        $poll = $this->route('poll');
        $rules = [
            'link_id' => ['nullable', 'integer', Rule::exists('short_links', 'id')->where('poll_id', $poll->id)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'suspicious' => ['nullable', 'boolean'],
        ];
        if ($this->routeIs('polls.stats', 'api.stats')) {
            $rules['question_id'] = [
                'nullable', 'required_with:option_id', 'integer',
                Rule::exists('questions', 'id')->where(fn ($query) => $query->where('poll_id', $poll->id)
                    ->whereIn('type', ['single', 'multiple'])),
            ];
            $questionId = filter_var($this->input('question_id'), FILTER_VALIDATE_INT) ?: 0;
            $rules['option_id'] = [
                'nullable', 'required_with:question_id', 'integer',
                Rule::exists('poll_options', 'id')->where('question_id', $questionId),
            ];
        }

        return $rules;
    }

    protected function getRedirectUrl(): string
    {
        return $this->url();
    }
}
