<?php

namespace Tests\Feature;

use App\Models\{PaperExam, Programme, ProgrammeDay, User};
use App\Services\TimetableImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The one-off records for the end of SCODEX 2026: Tuesday's final examination scores and the last attendance day. */
class FinalExaminationMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function run_migration(string $file): void
    {
        (require database_path('migrations/'.$file))->up();
    }

    public function test_scores_are_saved_only_for_accounts_that_still_carry_the_confirmed_name(): void
    {
        app(TimetableImporter::class)->run();
        DB::table('users')->insert([
            ['id' => 33, 'name' => 'Ebanehita Divine Ikhariale', 'email' => 'a@example.org', 'password' => 'x', 'role' => 'staff', 'active' => true],
            ['id' => 74, 'name' => 'Someone Else Entirely', 'email' => 'b@example.org', 'password' => 'x', 'role' => 'staff', 'active' => true],
        ]);

        $this->run_migration('2026_12_10_110000_record_final_examination_scores.php');
        $this->run_migration('2026_12_10_110000_record_final_examination_scores.php');

        $exam = PaperExam::sole();
        $this->assertSame(['Final examination', '2026-12-08'], [$exam->title, $exam->taken_on->toDateString()]);
        $this->assertSame([33 => 95.0], $exam->scores()->pluck('score', 'user_id')->map(fn ($s) => (float) $s)->all());
        $this->assertSame('Ikhariale, Ebanehita Divine', $exam->scores()->value('written_name'));
    }

    public function test_zainab_shehus_scans_before_week_4_become_absent(): void
    {
        app(TimetableImporter::class)->run();
        $programme = Programme::first();
        DB::table('users')->insert(['id' => 69, 'name' => 'Zainab Shehu Buddaraini', 'email' => 'z@example.org', 'password' => 'x', 'role' => 'staff', 'active' => true]);
        foreach (['2026-11-03', '2026-11-17', '2026-11-23'] as $date) {
            $day = ProgrammeDay::whereHas('week', fn ($q) => $q->where('programme_id', $programme->id))->whereDate('date', $date)->firstOrFail();
            DB::table('daily_attendance')->insert(['programme_id' => $programme->id, 'programme_day_id' => $day->id, 'user_id' => 69, 'status' => 'present', 'attendance_date' => $date, 'checked_in_at' => $date.' 10:28:16', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->run_migration('2026_12_10_130000_mark_zainab_shehu_absent_before_week_4.php');
        $this->run_migration('2026_12_10_130000_mark_zainab_shehu_absent_before_week_4.php');

        $this->assertSame(['2026-11-03' => 'absent', '2026-11-17' => 'absent', '2026-11-23' => 'present'], DB::table('daily_attendance')->where('user_id', 69)->orderBy('attendance_date')->pluck('status', 'attendance_date')->all());
        $this->assertSame(1, DB::table('daily_attendance')->where('user_id', 69)->whereNotNull('checked_in_at')->count());
        $this->assertSame(2, DB::table('attendance_audit_logs')->where('user_id', 69)->where('event', 'attendance.corrected')->count());
    }

    public function test_attendance_ends_on_tuesday_8_december(): void
    {
        app(TimetableImporter::class)->run();
        ProgrammeDay::query()->update(['attendance_required' => true]);
        $this->run_migration('2026_12_10_120000_end_attendance_on_8_december.php');

        $days = ProgrammeDay::whereHas('week', fn ($q) => $q->where('programme_id', Programme::first()->id))
            ->whereDate('date', '>=', '2026-12-08')->orderBy('date')->get()
            ->map(fn ($d) => [$d->date->toDateString(), (bool) $d->attendance_required, (bool) $d->cancelled])->all();
        $this->assertSame([
            ['2026-12-08', true, false],
            ['2026-12-09', false, false],
            ['2026-12-10', false, true],
            ['2026-12-11', false, true],
        ], $days);
    }
}
