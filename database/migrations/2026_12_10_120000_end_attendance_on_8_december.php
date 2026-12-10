<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Attendance for SCODEX 2026 ended on Tuesday 8 December 2026, the day of the final examination. Wednesday 9 December
     * was the closing dinner, with no attendance taken, so it stays a programme day but no longer counts towards anyone's
     * attendance. Thursday 10 and Friday 11 December did not take place.
     */
    public function up(): void
    {
        $programme = DB::table('programmes')->where('code', 'ICRC-2026')->first();
        if (! $programme) {
            return;
        }
        $days = DB::table('programme_days')->whereIn('programme_week_id', DB::table('programme_weeks')->where('programme_id', $programme->id)->pluck('id'));
        (clone $days)->whereDate('date', '2026-12-09')->update(['attendance_required' => false, 'updated_at' => now()]);
        (clone $days)->whereDate('date', '>=', '2026-12-10')->whereDate('date', '<=', '2026-12-11')->update(['attendance_required' => false, 'cancelled' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The days are left as they are: restoring them would mark everyone absent for days that did not take attendance.
    }
};
