<?php

namespace App\Models;

use App\Services\Access;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** One person's answers to the end-of-programme survey, which opens once at the day and time set in Data tools. */
class ProgrammeSurvey extends Model
{
    protected $table = 'programme_survey_responses';

    protected $guarded = [];

    protected $casts = ['answers' => 'array', 'submitted_at' => 'datetime'];

    public const SCALE = [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'];

    /** The survey's sections and questions, numbered 1–30 in order. A question is a rating (1–5), a choice or a written answer. */
    public const SECTIONS = [
        'The programme overall' => [
            'q1' => ['Overall, how would you rate SCODEX 2026?'],
            'q2' => ['How well did the programme meet the objectives explained at the start?'],
            'q3' => ['How well has the programme prepared you for your role at ICRC?'],
            'q4' => ['How likely are you to recommend this programme to future new staff?'],
        ],
        'Content and learning' => [
            'q5' => ['How relevant were the topics to your job responsibilities?'],
            'q6' => ['How well do you now understand ICRC\'s mandate, structure and functions?'],
            'q7' => ['How well do you now understand PPP processes and the concession lifecycle?'],
            'q8' => ['How would you rate the balance between theory and practical work (case studies, exercises)?'],
            'q9' => ['How was the depth of the content?', 'choice', ['Too basic', 'About right', 'Too advanced']],
            'q10' => ['How useful were the learning materials shared on the portal?'],
        ],
        'Facilitators and delivery' => [
            'q11' => ['How knowledgeable were the facilitators on their subjects?'],
            'q12' => ['How clear and well-organised were the presentations?'],
            'q13' => ['How well did facilitators encourage questions and take part in discussion?'],
            'q14' => ['How well were sessions kept to time?'],
        ],
        'Assessments' => [
            'q15' => ['How fairly did the assessments test what was taught?'],
            'q16' => ['How clear were the assessment instructions and time limits?'],
            'q17' => ['How useful were the results and explanations after each assessment?'],
        ],
        'Structure and pace' => [
            'q18' => ['How was the programme length of six weeks?', 'choice', ['Too short', 'About right', 'Too long']],
            'q19' => ['How would you rate the daily schedule and pace?'],
            'q20' => ['How useful were the group activities and presentations?'],
        ],
        'Portal, venue and logistics' => [
            'q21' => ['How easy was the portal to use (timetable, materials, assessments)?'],
            'q22' => ['How smooth was signing in and out with your badge?'],
            'q23' => ['How clear and timely were announcements and emails?'],
            'q24' => ['How would you rate the venue, seating and comfort?'],
            'q25' => ['How would you rate the ICT equipment and internet connection?'],
            'q26' => ['How would you rate the food and refreshments?'],
            'q27' => ['How helpful was the organising team when you needed support?'],
        ],
        'In your own words' => [
            'q28' => ['What were the most valuable parts of the programme for you?', 'text'],
            'q29' => ['What should be improved, added or removed for future programmes?', 'text'],
            'q30' => ['Any other comments?', 'text', null, false],
        ],
    ];

    public static ?bool $ready = null;

    /** Whether responses can be stored yet, so the app keeps working before that migration has run. */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('programme_survey_responses');
    }

    /** @return array<string, array{number:int, section:string, text:string, type:string, options:?array, required:bool}> */
    public static function questions(): array
    {
        $questions = [];
        foreach (self::SECTIONS as $section => $items) {
            foreach ($items as $key => $q) {
                $questions[$key] = ['number' => count($questions) + 1, 'section' => $section, 'text' => $q[0], 'type' => $q[1] ?? 'rating', 'options' => $q[2] ?? null, 'required' => $q[3] ?? true];
            }
        }

        return $questions;
    }

    /**
     * Every question with its results from these sent responses: an average and a count per score for ratings,
     * a count per option for choices, and every written answer for text questions.
     */
    public static function summary(\Illuminate\Support\Collection $responses): \Illuminate\Support\Collection
    {
        return collect(self::questions())->map(function ($q, $key) use ($responses) {
            $values = $responses->map(fn ($s) => $s->answers[$key] ?? null)->filter(fn ($v) => $v !== null && $v !== '');
            if ($q['type'] === 'rating') {
                $q['average'] = $values->isNotEmpty() ? round($values->avg(), 1) : null;
                $q['counts'] = collect(self::SCALE)->keys()->mapWithKeys(fn ($n) => [$n => $values->filter(fn ($v) => (int) $v === $n)->count()])->all();
            } elseif ($q['type'] === 'choice') {
                $q['counts'] = collect($q['options'])->mapWithKeys(fn ($o) => [$o => $values->filter(fn ($v) => $v === $o)->count()])->all();
            } else {
                $q['answers'] = $values->values()->all();
            }
            $q['answered'] = $values->count();

            return $q;
        });
    }

    /** The schedule set in Data tools: whether it is switched on and when it opens (programme time). */
    public static function schedule(Programme $programme): array
    {
        $saved = $programme->settings['survey'] ?? [];
        $opens = isset($saved['opens_at']) ? rescue(fn () => Carbon::parse($saved['opens_at'], $programme->timezone), null, false) : null;

        return ['enabled' => (bool) ($saved['enabled'] ?? false), 'opens_at' => $opens];
    }

    /** Whether staff can answer the survey right now. */
    public static function isOpen(Programme $programme): bool
    {
        $schedule = self::schedule($programme);

        return self::ready() && $schedule['enabled'] && $schedule['opens_at'] && now()->gte($schedule['opens_at']);
    }

    /** Whether this person should still answer: active staff in the programme, survey open, not sent yet. */
    public static function pendingFor(?User $user): bool
    {
        return self::ready() && self::isOpen(Access::programme()) && self::owes($user);
    }

    /**
     * When the survey pops up for this person: the opening time, if it is today or past and they have not sent it.
     * The page times the popup, so it also appears on a page left open since before the opening time.
     */
    public static function opensFor(?User $user): ?Carbon
    {
        if (! self::ready()) {
            return null;
        }
        $schedule = self::schedule(Access::programme());
        if (! $schedule['enabled'] || ! $schedule['opens_at'] || now()->lt($schedule['opens_at']->copy()->subDay()) || ! self::owes($user)) {
            return null;
        }

        return $schedule['opens_at'];
    }

    /** Active staff in the programme who have not sent the survey. */
    private static function owes(?User $user): bool
    {
        if (! $user || $user->role !== 'staff' || ! $user->active) {
            return false;
        }
        $programme = Access::programme();

        return $user->programmes()->whereKey($programme->id)->exists()
            && ! self::where('programme_id', $programme->id)->where('user_id', $user->id)->whereNotNull('submitted_at')->exists();
    }

    /** Answers saved so far by someone who has not sent the survey yet. */
    public static function draftFor(User $user): array
    {
        return self::where('programme_id', Access::programme()->id)->where('user_id', $user->id)->whereNull('submitted_at')->first()?->answers ?? [];
    }

    /** A valid answer to the question, or null for none (an empty or invalid value). */
    public static function clean(array $q, mixed $value): int|string|null
    {
        if ($value === null || is_array($value) || trim((string) $value) === '') {
            return null;
        }

        return match ($q['type']) {
            'rating' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]) ?: null,
            'choice' => in_array($value, $q['options'], true) ? $value : null,
            default => mb_substr(trim((string) $value), 0, 3000),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
