<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'type',
        'text',
        'required',
        'position',
        'min_choices',
        'max_choices',
        'scale_max',
    ];

    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'position' => 'integer',
            'min_choices' => 'integer',
            'max_choices' => 'integer',
            'scale_max' => 'integer',
        ];
    }

    public function options()
    {
        return $this->hasMany(PollOption::class)->orderBy('position')->orderBy('id');
    }
}
