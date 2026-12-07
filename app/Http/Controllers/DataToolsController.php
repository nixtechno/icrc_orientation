<?php

namespace App\Http\Controllers;

use App\Services\{Access, AttendanceService, AttendanceSync, BadgeService};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * One-off maintenance jobs administrators run from Programme settings instead of the server command line:
 * attendance days, sign-ins from badge print times, badges printed without being recorded, collected badges, the daily feedback time, the end-of-programme survey, clearing the cache and database updates.
 */
class DataToolsController extends Controller
{
    /** Figures for the Data tools tab, showing what each job would change before it runs. */
    public static function overview(Request $r): array
    {
        $service = app(AttendanceService::class);
        $days = $service->days()->orderBy('date')->get();
        $date = $r->query('signin_date') ?: now('Africa/Lagos')->toDateString();
        $day = $days->first(fn ($d) => $d->date->toDateString() === $date) ?? $days->first();

        return [
            'venue' => AttendanceSync::venue(),
            'days' => $days,
            'notAllDay' => $days->where('cancelled', false)->filter(fn ($d) => ! $d->attendance_required || substr((string) $d->checkin_opens, 0, 5) !== '00:00' || substr((string) $d->checkout_closes, 0, 5) !== '23:59' || $d->late_after)->count(),
            'signinDay' => $day,
            'signins' => $day ? $service->signInFromBadgePrints($day, false) : null,
            'signedOutOnly' => $day ? $service->signedOutOnly($day) : collect(),
            'uncollected' => app(BadgeService::class)->markPrintedCollected(false),
            'unrecorded' => app(BadgeService::class)->unrecordedPrints(),
            'pending' => self::pendingMigrations(),
            'feedbackTime' => \App\Models\TrainingFeedback::ready() ? \App\Models\TrainingFeedback::time(Access::programme()) : null,
            'feedbackOn' => \App\Models\TrainingFeedback::enabled(Access::programme()),
            'survey' => \App\Models\ProgrammeSurvey::ready() ? [...\App\Models\ProgrammeSurvey::schedule(Access::programme()), 'open' => \App\Models\ProgrammeSurvey::isOpen(Access::programme()), 'responses' => \App\Models\ProgrammeSurvey::whereNotNull('submitted_at')->where('programme_id', Access::programme()->id)->count()] : null,
        ];
    }

    /** @return list<string> database updates that have not been applied yet */
    public static function pendingMigrations(): array
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return array_keys($migrator->getMigrationFiles([database_path('migrations')]));
        }

        return array_values(array_diff(array_keys($migrator->getMigrationFiles([database_path('migrations')])), $migrator->getRepository()->getRan()));
    }

    public function run(Request $r, string $job)
    {
        abort_unless($r->user()->role === 'admin', 403);
        Access::enrolled();
        // Day settings, attendance and badge state belong to the live site; venues copy them on the next sync.
        abort_if(! in_array($job, ['database', 'cache'], true) && AttendanceSync::venue(), 422, 'Run this on the live site. The venue copies the result on its next sync.');
        $back = redirect('/settings?tab=tools');

        return match ($job) {
            'attendance-days' => $back->with('success', 'Attendance is now taken all day, with no late time, on '.app(AttendanceService::class)->takeAttendanceAllDay().' programme days.'),
            'signins' => $this->signIns($r, $back),
            'signed-out-only' => $this->signedOutOnly($r),
            'badges-printed' => $back->with('success', app(BadgeService::class)->recordPrints(array_map('intval', $r->validate(['badges' => 'required|array|min:1', 'badges.*' => 'integer'])['badges'])).' badges are now marked printed and collected.'),
            'badges-collected' =>$back->with('success', app(BadgeService::class)->markPrintedCollected().' printed badges are now marked as collected at their print time.'),
            'feedback-time' => $this->feedbackTime($r, $back),
            'survey' => $this->survey($r, $back),
            'database' => $this->database($back),
            'cache' => $this->clearCache($back),
            default => abort(404),
        };
    }

    /** Whether the daily training feedback pops up, and at what time, in programme time. */
    private function feedbackTime(Request $r, $back)
    {
        $time = $r->validate(['time' => 'required|date_format:H:i'])['time'];
        $on = $r->boolean('enabled');
        $programme = Access::programme();
        $before = ['time' => \App\Models\TrainingFeedback::time($programme), 'enabled' => \App\Models\TrainingFeedback::enabled($programme)];
        $programme->update(['settings' => [...($programme->settings ?? []), 'feedback_time' => $time, 'feedback_enabled' => $on]]);
        Access::audit('training.feedback_time', (string) $programme->id, $before, ['time' => $time, 'enabled' => $on]);

        return $back->with('success', $on ? 'Daily training feedback is on and opens at '.$time.'.' : 'Daily training feedback is switched off. Staff will not be asked for it.');
    }

    /** Switches the end-of-programme survey on or off and sets the day and time it opens, in programme time. */
    private function survey(Request $r, $back)
    {
        abort_unless(\App\Models\ProgrammeSurvey::ready(), 422, 'Apply the database updates first.');
        $v = $r->validate(['enabled' => 'nullable|boolean', 'date' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i']);
        $programme = Access::programme();
        $before = $programme->settings['survey'] ?? null;
        $survey = ['enabled' => $r->boolean('enabled'), 'opens_at' => $v['date'].' '.$v['time']];
        $programme->update(['settings' => [...($programme->settings ?? []), 'survey' => $survey]]);
        Access::audit('programme_survey.schedule', (string) $programme->id, $before, $survey);
        $when = Carbon::parse($survey['opens_at'])->format('l j F Y').' at '.Carbon::parse($survey['opens_at'])->format('H:i');

        return $back->with('success', $survey['enabled'] ? 'The end-of-programme survey opens for staff on '.$when.'.' : 'The end-of-programme survey is switched off. Staff cannot see it.');
    }

    private function signIns(Request $r, $back)
    {
        $date = $r->validate(['date' => 'required|date_format:Y-m-d'])['date'];
        $day = app(AttendanceService::class)->days()->whereDate('date', $date)->first();
        abort_unless($day, 422, 'Choose a programme day.');
        $counts = app(AttendanceService::class)->signInFromBadgePrints($day);
        Access::audit('attendance.signin_from_badges', (string) $day->id, null, $counts);

        return redirect('/settings?tab=tools&signin_date='.$date)->with('success', $day->date->format('l j F').': '.$counts['updated'].' records got their sign-in from the badge print time and '.$counts['created'].' records were added for staff with a printed badge and no scan.');
    }

    private function signedOutOnly(Request $r)
    {
        $v = $r->validate(['date' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i', 'records' => 'required|array|min:1', 'records.*' => 'integer']);
        $day = app(AttendanceService::class)->days()->whereDate('date', $v['date'])->first();
        abort_unless($day, 422, 'Choose a programme day.');
        $count = app(AttendanceService::class)->signInSignedOutOnly($day, array_map('intval', $v['records']), Carbon::parse($v['date'].' '.$v['time'], 'Africa/Lagos'));

        return redirect('/settings?tab=tools&signin_date='.$v['date'])->with('success', $day->date->format('l j F').': '.$count.' '.($count === 1 ? 'person who only signed out now has' : 'people who only signed out now have').' a sign-in.');
    }

    /** Clears cached configuration, routes, views and data, as needed after new code is uploaded. */
    private function clearCache($back)
    {
        Artisan::call('optimize:clear');
        Access::audit('cache.clear', 'cache');

        return $back->with('success', 'The cache has been cleared. Pages, routes and settings now use the latest uploaded code.');
    }

    private function database($back)
    {
        $pending = self::pendingMigrations();
        if (! $pending) {
            return $back->with('success', 'The database is already up to date.');
        }
        Artisan::call('migrate', ['--force' => true]);
        Access::audit('database.migrate', 'migrations', null, ['applied' => $pending]);

        return $back->with('success', 'Database updated: '.count($pending).' '.(count($pending) === 1 ? 'update' : 'updates').' applied.');
    }
}
