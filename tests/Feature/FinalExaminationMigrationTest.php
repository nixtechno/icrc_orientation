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
