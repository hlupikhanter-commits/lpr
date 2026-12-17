<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShortLink extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title',
        'code',
        'active',
        'submission_limit',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function poll()
    {
        return $this->belongsTo(Poll::class)->withTrashed();
    }
}
