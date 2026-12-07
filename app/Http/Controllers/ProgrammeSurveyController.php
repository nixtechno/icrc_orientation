<?php

namespace App\Http\Controllers;

use App\Models\ProgrammeSurvey;
use App\Services\Access;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProgrammeSurveyController extends Controller
{
    /** Saves answers as they are given, so the survey can be finished later, on any device. Empty answers are cleared. */
    public function progress(Request $r)
    {
        abort_unless(ProgrammeSurvey::pendingFor($r->user()), 422, 'The survey is not open, or you have already sent it.');
        $r->validate(['answers' => 'required|array']);
        $questions = ProgrammeSurvey::questions();
        $given = array_intersect_key($r->input('answers'), $questions);

        $answers = DB::transaction(function () use ($r, $questions, $given) {
            $draft = $this->draft($r->user()->id);
            $answers = $draft->answers ?? [];
            foreach ($given as $key => $value) {
                $clean = ProgrammeSurvey::clean($questions[$key], $value);
                if ($clean === null) unset($answers[$key]); else $answers[$key] = $clean;
            }
            $draft->update(['answers' => $answers]);

            return $answers;
        });

        return response()->json(['answered' => count($answers), 'of' => count($questions)]);
    }

    public function store(Request $r)
    {
        abort_unless(ProgrammeSurvey::pendingFor($r->user()), 422, 'The survey is not open, or you have already sent it.');
        $questions = ProgrammeSurvey::questions();
        $rules = [];
        foreach ($questions as $key => $q) {
            $rules[$key] = [$q['required'] ? 'required' : 'nullable', ...match ($q['type']) {
                'rating' => ['integer', 'between:1,5'],
                'choice' => ['string', 'in:'.implode(',', $q['options'])],
                default => ['string', 'max:3000'],
            }];
        }
        $v = $r->validate($rules, collect($questions)->mapWithKeys(fn ($q, $key) => [$key.'.required' => 'Answer question '.$q['number'].'.'])->all(), collect($questions)->mapWithKeys(fn ($q, $key) => [$key => 'question '.$q['number']])->all());
        $answers = collect($questions)->map(fn ($q, $key) => ProgrammeSurvey::clean($q, $v[$key] ?? null))->all();

        DB::transaction(function () use ($r, $answers) {
            $response = $this->draft($r->user()->id);
            abort_if($response->submitted_at, 422, 'You have already sent the survey.');
            $response->update(['answers' => $answers, 'submitted_at' => now()]);
            Access::audit('programme_survey.submit', (string) $response->id);
        });

        return back()->with('success', 'Thank you. Your feedback on SCODEX 2026 has been recorded.');
    }

    /** Averages for each rating, counts for each choice, every written answer and who has yet to respond. */
    public function results()
    {
        Access::manage('reports');
        abort_unless(ProgrammeSurvey::ready(), 404);
        $programme = Access::programme();
        $all = ProgrammeSurvey::where('programme_id', $programme->id)->get();
        $responses = $all->whereNotNull('submitted_at');
        $started = $all->whereNull('submitted_at')->filter(fn ($s) => $s->answers)->pluck('user_id')->all();
        $staff = Access::staff()->where('active', true)->get();
        $questions = collect(ProgrammeSurvey::questions())->map(function ($q, $key) use ($responses) {
            $values = $responses->map(fn ($s) => $s->answers[$key] ?? null)->filter(fn ($v) => $v !== null && $v !== '');
            if ($q['type'] === 'rating') {
                $q['average'] = $values->isNotEmpty() ? round($values->avg(), 1) : null;
                $q['counts'] = collect(ProgrammeSurvey::SCALE)->keys()->mapWithKeys(fn ($n) => [$n => $values->filter(fn ($v) => (int) $v === $n)->count()])->all();
            } elseif ($q['type'] === 'choice') {
                $q['counts'] = collect($q['options'])->mapWithKeys(fn ($o) => [$o => $values->filter(fn ($v) => $v === $o)->count()])->all();
            } else {
                $q['answers'] = $values->values()->all();
            }
            $q['answered'] = $values->count();

            return $q;
        });

        return view('programme-survey-results', [
            'questions' => $questions, 'responses' => $responses->count(), 'staffCount' => $staff->count(), 'started' => $started,
            'waiting' => $staff->whereNotIn('id', $responses->pluck('user_id'))->sortBy(fn ($u) => mb_strtolower($u->name))->values(),
            'schedule' => ProgrammeSurvey::schedule($programme), 'open' => ProgrammeSurvey::isOpen($programme),
        ]);
    }

    /** This person's response row, locked for the update; made the first time they answer. */
    private function draft(int $userId): ProgrammeSurvey
    {
        $key = ['programme_id' => Access::programme()->id, 'user_id' => $userId];
        try {
            return ProgrammeSurvey::where($key)->lockForUpdate()->first() ?? ProgrammeSurvey::create([...$key, 'answers' => []]);
        } catch (UniqueConstraintViolationException) {
            // Two saves arrived together; the other one made the row.
            return ProgrammeSurvey::where($key)->lockForUpdate()->firstOrFail();
        }
    }
}
