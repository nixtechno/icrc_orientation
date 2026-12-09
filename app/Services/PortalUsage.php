<?php

namespace App\Services;

use App\Models\Programme;
use App\Models\ProgrammeSurvey;
use App\Models\TrainingFeedback;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much the SCODEX portal was used during the programme, for the programme report: accounts, attendance, assessments,
 * materials, communication and feedback. Counts come straight from the live records.
 */
class PortalUsage
{
    public const METHODS = ['scanner' => 'Badge scanned at the venue', 'device' => 'Own phone (registered device)', 'badge_print' => 'Badge printed on arrival', 'manual' => 'Entered by staff'];

    /** @return list<array{title:string, rows:list<array{0:string, 1:int|string, 2?:string}>}> */
    public function figures(Programme $p): array
    {
        $staff = Access::staff()->pluck('users.id');
        $active = Access::staff()->where('active', true);
        $enrolled = fn (string $role) => DB::table('users')->where('role', $role)
            ->whereIn('id', DB::table('enrolments')->where('programme_id', $p->id)->select('user_id'))->count();
        $today = now($p->timezone)->toDateString();
        $days = DB::table('programme_days')->join('programme_weeks', 'programme_weeks.id', '=', 'programme_days.programme_week_id')
            ->where('programme_weeks.programme_id', $p->id)->where('programme_days.cancelled', false);
        $attendance = DB::table('daily_attendance')->where('programme_id', $p->id);
        $quizzes = DB::table('activities')->where('programme_id', $p->id)->where('kind', 'quiz')->where('published', true)->pluck('id');
        $sent = DB::table('submissions')->whereIn('activity_id', $quizzes)->whereNotNull('submitted_at');
        $sessions = DB::table('programme_sessions')->whereIn('programme_day_id', (clone $days)->select('programme_days.id'))->pluck('id');

        $sections = [
            ['title' => 'Accounts and profiles', 'rows' => [
                ['Staff enrolled in the programme', $staff->count()],
                ['Staff accounts activated', (clone $active)->count()],
                ['Invitations sent to staff', DB::table('invitations')->whereIn('user_id', $staff)->count()],
                ['Invitations accepted', DB::table('invitations')->whereIn('user_id', $staff)->whereNotNull('used_at')->count()],
                ['Staff with a passport photograph', (clone $active)->whereNotNull('photo_path')->count()],
                ['Staff with gender recorded', (clone $active)->whereNotNull('gender')->count()],
                ['Facilitator accounts', $enrolled('facilitator')],
                ['Administrator accounts', $enrolled('admin')],
            ]],
            ['title' => 'Attendance and badges', 'rows' => [
                ['Programme days held so far', (clone $days)->where('programme_days.date', '<=', $today)->count()],
                ['Attendance records', (clone $attendance)->count()],
                ...collect(['present' => 'Marked present', 'late' => 'Marked late', 'excused' => 'Excused', 'absent' => 'Marked absent'])
                    ->map(fn ($label, $status) => [$label, (clone $attendance)->where('status', $status)->count()])->values()->all(),
                ...(clone $attendance)->whereNotNull('signin_method')->select('signin_method', DB::raw('count(*) as total'))->groupBy('signin_method')->orderByDesc('total')->get()
                    ->map(fn ($m) => ['Signed in: '.(self::METHODS[$m->signin_method] ?? ucfirst(str_replace('_', ' ', $m->signin_method))), (int) $m->total])->all(),
                ['Signed out', (clone $attendance)->whereNotNull('checked_out_at')->count()],
                ['Phones registered for attendance', DB::table('attendance_devices')->whereIn('user_id', $staff)->whereNull('revoked_at')->count()],
                ['Badges printed', DB::table('badges')->where('programme_id', $p->id)->whereNotNull('printed_at')->count()],
                ['Badges collected', DB::table('badges')->where('programme_id', $p->id)->whereNotNull('collected_at')->count()],
            ]],
            ['title' => 'Assessments', 'rows' => [
                ['Assessments published', $quizzes->count()],
                ['Questions in those assessments', DB::table('questions')->whereIn('activity_id', $quizzes)->count()],
                ['Assessments sent by staff', (clone $sent)->count()],
                ['Sent automatically (time ran out or the assessment was left)', (clone $sent)->whereNotNull('submission_reason')->where('submission_reason', '!=', 'manual')->count()],
                ['Feedback given after an assessment', Schema::hasTable('assessment_feedback') ? DB::table('assessment_feedback')->whereIn('activity_id', $quizzes)->count() : 0],
                ['Assignments and presentations set on the portal', DB::table('activities')->where('programme_id', $p->id)->whereIn('kind', ['assignment', 'presentation'])->where('published', true)->count(), 'Assignments and presentations were mostly handled outside the portal.'],
            ]],
            ['title' => 'Learning materials and communication', 'rows' => [
                ['Learning materials published', DB::table('resources')->where('programme_id', $p->id)->where('published', true)->count()],
                ['Announcements published', DB::table('announcements')->where('programme_id', $p->id)->whereNotNull('published_at')->count()],
                ['Questions asked by staff during sessions', DB::table('session_questions')->whereIn('session_id', $sessions)->count()],
            ]],
            ['title' => 'Feedback', 'rows' => [
                ['Daily training feedback forms sent', TrainingFeedback::ready() ? DB::table('training_feedback')->where('programme_id', $p->id)->count() : 0],
                ['End-of-programme surveys sent', ProgrammeSurvey::ready() ? DB::table('programme_survey_responses')->where('programme_id', $p->id)->whereNotNull('submitted_at')->count() : 0],
            ]],
            ['title' => 'Activity log', 'rows' => [
                ['Actions recorded in the audit log', DB::table('audit_logs')->count(), 'Across the whole portal, including administration.'],
            ]],
        ];

        return $sections;
    }
}
