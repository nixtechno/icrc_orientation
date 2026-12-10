<?php

namespace App\Services;

use App\Models\{Activity, DailyAttendance, PaperExam, PaperExamScore, ProgrammeDay, ProgrammeSession, Submission, User};
use Illuminate\Support\Collection;

/**
 * Gathers one person's record for their printable report card: attendance and assessment scores for each programme
 * day, and every assessment with the cohort average. It only reports what is recorded; it does not grade.
 */
class ReportCard
{
    /** Cohort averages already worked out, so a page of every report card asks once per assessment. */
    private array $cohorts = [];

    /** Everyone's best marked score on an assessment, averaged. */
    private function cohort(int $activityId): ?float
    {
        if (! array_key_exists($activityId, $this->cohorts)) {
            $best = Submission::where('activity_id', $activityId)->whereNotNull('submitted_at')->whereNotNull('score')->selectRaw('user_id, MAX(score) as best')->groupBy('user_id')->pluck('best');
            $this->cohorts[$activityId] = $best->isNotEmpty() ? round($best->avg(), 1) : null;
        }

        return $this->cohorts[$activityId];
    }

    /** Paper exams with their cohort averages, worked out once for a page of every report card. */
    private ?\Illuminate\Support\Collection $papers = null;

    private function papers(int $programmeId): \Illuminate\Support\Collection
    {
        return $this->papers ??= PaperExam::ready()
            ? PaperExam::where('programme_id', $programmeId)->withAvg('scores', 'score')->orderBy('taken_on')->get()
            : collect();
    }

    public function for(User $user): array
    {
        $programme = Access::programme();
        $zone = $programme->timezone;
        $today = now($zone)->toDateString();
        $days = app(AttendanceService::class)->days()->with('week')->where('cancelled', false)
            ->whereBetween('date', [$programme->starts_on->toDateString(), $programme->ends_on->toDateString()])->orderBy('date')->get();
        $records = DailyAttendance::where('programme_id', $programme->id)->where('user_id', $user->id)->get()->keyBy('programme_day_id');

        $activities = Activity::where('programme_id', $programme->id)->where('published', true)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id))->with('questions')->get();
        $mine = Submission::whereIn('activity_id', $activities->modelKeys())->where('user_id', $user->id)->whereNotNull('submitted_at')->get()->groupBy('activity_id');
        $sessionDays = ProgrammeSession::whereIn('id', $activities->pluck('session_id')->filter())->pluck('programme_day_id', 'id');
        // An activity belongs to the day of its timetable session, or else the day it is due.
        $dayOf = fn (Activity $a) => $sessionDays[$a->session_id] ?? $days->first(fn ($d) => $a->due_at && $d->date->toDateString() === $a->due_at->timezone($zone)->toDateString())?->id;

        $quizzes = $activities->where('kind', 'quiz')->sortBy(fn ($a) => $a->due_at)->values()->map(function (Activity $a) use ($mine, $dayOf, $days) {
            $best = $mine->get($a->id)?->whereNotNull('score')->sortByDesc('score')->first();
            $submitted = $mine->has($a->id);
            $dayId = $dayOf($a);

            return [
                'activity' => $a, 'title' => $a->title, 'paper' => false, 'day' => $days->firstWhere('id', $dayId), 'total' => (float) $a->questions->sum('points'),
                'score' => $best ? (float) $best->score : null,
                'status' => $best ? 'marked' : ($submitted ? 'awaiting' : ($a->due_at && $a->due_at->isPast() ? 'missed' : 'open')),
                'cohort' => $this->cohort($a->id),
            ];
        });
        // An exam written on paper is one more assessment, marked out of 100. Without a recorded score it counts as missed.
        $exams = $this->papers($programme->id);
        $myPapers = $exams->isEmpty() ? collect() : PaperExamScore::whereIn('paper_exam_id', $exams->modelKeys())->where('user_id', $user->id)->pluck('score', 'paper_exam_id');
        $quizzes = $quizzes->concat($exams->map(fn (PaperExam $e) => [
            'activity' => null, 'title' => $e->title, 'paper' => true, 'total' => 100.0,
            'day' => $days->first(fn ($d) => $d->date->toDateString() === $e->taken_on->toDateString()),
            'score' => $myPapers->has($e->id) ? (float) $myPapers[$e->id] : null,
            'status' => $myPapers->has($e->id) ? 'marked' : 'missed',
            'cohort' => $e->scores_avg_score === null ? null : round((float) $e->scores_avg_score, 1),
        ]))->values();

        // Each published assessment set for this person carries the same weight, whatever it was marked out of, and one
        // they missed counts as zero. Assessments not yet due, or sent and still awaiting marking, are left out until
        // they have a result.
        $counted = $quizzes->whereIn('status', ['marked', 'missed'])->filter(fn ($q) => $q['total'] > 0);
        $assessmentAverage = $counted->isNotEmpty() ? round($counted->avg(fn ($q) => 100 * ($q['score'] ?? 0) / $q['total']), 1) : null;

        $byDay = $quizzes->filter(fn ($q) => $q['day'])->groupBy(fn ($q) => $q['day']->id);
        $grid = $days->groupBy(fn ($d) => $d->week?->number ?? 0)->map(fn (Collection $week) => $week->map(function (ProgrammeDay $d) use ($records, $byDay, $today) {
            $record = $records->get($d->id);
            $past = $d->date->toDateString() < $today || ($d->date->toDateString() === $today && $record);
            $status = in_array($record?->status, ['present', 'late', 'excused', 'absent'], true) ? $record->status
                : ($past && $d->attendance_required ? 'absent' : ($d->date->toDateString() > $today ? 'upcoming' : 'none'));
            $quizzes = $byDay->get($d->id, collect());
            $marked = $quizzes->where('status', 'marked');

            return ['day' => $d, 'attendance' => $status,
                'score' => $marked->isNotEmpty() ? $marked->sum('score') : null, 'total' => $marked->isNotEmpty() ? $marked->sum('total') : null,
                'quiz' => $quizzes->isEmpty() ? 'none' : ($marked->isNotEmpty() ? 'marked' : ($quizzes->contains('status', 'awaiting') ? 'awaiting' : ($quizzes->contains('status', 'missed') ? 'missed' : 'open')))];
        }));
        $counted = $grid->flatten(1)->countBy('attendance');
        $tally = collect(['present', 'late', 'excused', 'absent'])->mapWithKeys(fn ($s) => [$s => $counted->get($s, 0)]);

        return [
            'programme' => $programme, 'user' => $user, 'days' => $days, 'grid' => $grid, 'tally' => $tally,
            'attendance' => app(AttendanceService::class)->summary($user), 'quizzes' => $quizzes, 'assessmentAverage' => $assessmentAverage,
            'generatedAt' => now($zone),
        ];
    }
}
