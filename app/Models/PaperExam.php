<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** An exam written on paper and marked by hand; only each person's final percentage is recorded. */
class PaperExam extends Model
{
    use Concerns\HasPublicSlug;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['taken_on' => 'date'];
    }

    public static ?bool $ready = null;

    /** Whether the tables exist yet, so report cards keep working before the migration has run. */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('paper_exam_scores');
    }

    public function scores()
    {
        return $this->hasMany(PaperExamScore::class);
    }
}
