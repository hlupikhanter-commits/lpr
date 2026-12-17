<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    protected $redirectRoute = 'login';

    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]+$/D'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }
}
