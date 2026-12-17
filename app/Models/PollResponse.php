<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PollResponse extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'short_link_id',
        'browser_hash',
        'form_hash',
        'ip',
        'user_agent',
        'submitted_at',
        'duration_seconds',
        'suspicious',
        'excluded',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'suspicious' => 'boolean',
            'excluded' => 'boolean',
        ];
    }

    public function link()
    {
        return $this->belongsTo(ShortLink::class, 'short_link_id')->withTrashed();
    }

    public function answers()
    {
        return $this->hasMany(Answer::class)->orderBy('position');
    }
}
