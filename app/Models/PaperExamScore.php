<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaperExamScore extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['score' => 'float'];
    }

    public function exam()
    {
        return $this->belongsTo(PaperExam::class, 'paper_exam_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
