<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Answer extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'question_id',
        'question_text',
        'position',
        'text_value',
        'scale_value',
        'answered',
    ];

    protected function casts(): array
    {
        return [
            'answered' => 'boolean',
        ];
    }

    public function choices()
    {
        return $this->belongsToMany(PollOption::class, 'answer_choices')->withPivot('option_text', 'position')->orderByPivot('position');
    }
}
