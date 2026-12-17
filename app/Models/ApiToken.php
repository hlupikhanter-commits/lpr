<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiToken extends Model
{
    protected $fillable = [
        'title',
        'user_id',
        'token_hash',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
