<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PollIndexRequest extends FormRequest
{
    protected $redirectRoute = 'polls.index';

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['draft', 'published', 'closed'])],
            'sort' => ['nullable', Rule::in(['recent', 'oldest', 'most', 'fewest'])],
        ];
    }
}
