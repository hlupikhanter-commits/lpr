<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function rules(): array
    {
        $unique = Rule::unique('categories', 'normalized_title');
        if ($this->route('category')) {
            $unique->ignore($this->route('category'));
        }

        return [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'normalized_title' => ['required', 'string', $unique],
        ];
    }

    protected function prepareForValidation(): void
    {
        $title = $this->input('title');
        if (is_string($title)) {
            $title = trim($title);
            $this->merge(['title' => $title, 'normalized_title' => mb_strtolower($title)]);
        }
    }

    public function messages(): array
    {
        return ['normalized_title.unique' => 'Категория с таким названием уже существует.'];
    }
}
