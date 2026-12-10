<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Zainab Shehu Buddaraini started attending in week 4. Her badge was scanned on Tuesday 3 November and Tuesday
     * 17 November before she had joined, so both days are corrected to absent and the scan times are cleared, since
     * some reports count any sign-in time as attendance. The change is noted on each record and in the attendance audit.
     */
    public function up(): void
    {
        $programme = DB::table('programmes')->where('code', 'ICRC-2026')->first();
        $user = DB::table('users')->where('id', 69)->where('name', 'Zainab Shehu Buddaraini')->first();
        if (! $programme || ! $user) {
            return;
        }
        $days = DB::table('programme_days')
            ->whereIn('programme_week_id', DB::table('programme_weeks')->where('programme_id', $programme->id)->pluck('id'))
            ->whereIn(DB::raw('date(date)'), ['2026-11-03', '2026-11-17'])->pluck('id');
        $records = DB::table('daily_attendance')->where('programme_id', $programme->id)->where('user_id', $user->id)
            ->whereIn('programme_day_id', $days)->where('status', '!=', 'absent')->get();

        DB::transaction(function () use ($programme, $user, $records) {
            foreach ($records as $record) {
                $was = $record->checked_in_at;
                DB::table('daily_attendance')->where('id', $record->id)->update([
                    'status' => 'absent', 'punctuality_status' => null, 'duration_seconds' => null,
                    'checked_in_at' => null, 'checked_out_at' => null,
                    'signin_method' => null, 'signout_method' => null, 'signin_scanned_by' => null, 'signout_scanned_by' => null,
                    'notes' => 'Marked absent: she started attending in week 4, so this scan was not counted.',
                    'updated_at' => now(),
                ]);
                DB::table('attendance_audit_logs')->insert([
                    'programme_id' => $programme->id, 'user_id' => $user->id, 'actor_id' => null, 'event' => 'attendance.corrected', 'verified' => true,
                    'reason' => "Marked absent for {$record->attendance_date}: she started attending in week 4. The scan at {$was} was cleared.",
                    'created_at' => now(), 'sync_uuid' => (string) Str::uuid(), 'origin' => 'online',
                ]);
            }
        });
    }

    public function down(): void
    {
        // Left as corrected: the scans were not hers to count.
    }
};
