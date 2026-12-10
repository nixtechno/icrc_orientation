<?php

namespace Tests\Feature;

use App\Models\{Activity, Badge, DailyAttendance, Programme, ProgrammeDay, ProgrammeSurvey, Question, Submission, User};
use App\Services\TimetableImporter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** The downloads gathered for the end-of-programme report: every report sheet, the survey results and portal usage. */
class ReportDownloadsTest extends TestCase
{
    use RefreshDatabase;

    private Programme $programme;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp(); app(TimetableImporter::class)->run();
        ProgrammeSurvey::$ready = null;
        $this->programme = Programme::first();
        $this->travelTo(Carbon::parse('2026-11-04 18:00', $this->programme->timezone));
        $this->admin = $this->person('admin', ['name' => 'Admin Person']);
    }

    private function person(string $role = 'staff', array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role, 'active' => true]);
        $user->forceFill($extra)->save();
        $user->programmes()->attach($this->programme->id);

        return $user;
    }

    private function workbook($response): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);
        unlink($path);

        return $book;
    }

    public function test_managers_print_every_active_participants_report_sheet_on_one_page(): void
    {
        $this->person('staff', ['name' => 'Zainab Yusuf', 'group_name' => 'B', 'staff_number' => 'SCODEX/ICRC/2026/09']);
        $this->person('staff', ['name' => 'Adaeze Okonkwo', 'group_name' => 'A', 'gender' => 'female']);
        $this->person('staff', ['name' => 'Chidi Gone', 'active' => false]);
        $staff = $this->person('staff', ['name' => 'Bola Staff', 'group_name' => 'A']);

        $this->actingAs($staff)->get('/manage/staff/report-cards')->assertForbidden();
        $this->actingAs($this->admin)->get('/manage/staff')->assertSee('href="/manage/staff/report-cards"', false);
        $this->get('/reports')->assertSee('Print all report sheets');
        $this->get('/manage/staff/report-cards')->assertOk()
            ->assertSee('3 report sheets, one per page, in name order.')
            ->assertSeeInOrder(['Adaeze Okonkwo', 'Female', 'Bola Staff', 'Zainab Yusuf', 'SCODEX/ICRC/2026/09'])
            ->assertDontSee('Chidi Gone')->assertDontSee('Admin Person')
            ->assertSee('break-before:page', false);
        $this->assertSame(3, substr_count($this->get('/manage/staff/report-cards')->getContent(), '<article class="sheet">'));
        $this->get('/manage/staff/report-cards?group=A')->assertOk()->assertSee('2 report sheets for group A')->assertDontSee('Zainab Yusuf');

        // One person's card still opens on its own.
        $this->get('/manage/staff/'.$staff->getRouteKey().'/report-card')->assertOk()->assertSee('Report card for Bola Staff')->assertSee('Daily Assessment');
    }

    public function test_managers_download_the_survey_results_without_names(): void
    {
        $answers = fn (array $overrides) => [...collect(ProgrammeSurvey::questions())->map(fn ($q) => match ($q['type']) {
            'rating' => 4, 'choice' => $q['options'][1], default => 'Good sessions.',
        })->all(), ...$overrides];
        $first = $this->person('staff', ['name' => 'Ngozi Answered']);
        $second = $this->person('staff', ['name' => 'Tunde Answered']);
        ProgrammeSurvey::create(['programme_id' => $this->programme->id, 'user_id' => $first->id, 'answers' => $answers(['q1' => 5, 'q9' => 'Too basic', 'q29' => '=1+1 more field visits']), 'submitted_at' => now()]);
        ProgrammeSurvey::create(['programme_id' => $this->programme->id, 'user_id' => $second->id, 'answers' => $answers(['q1' => 2]), 'submitted_at' => now()]);
        ProgrammeSurvey::create(['programme_id' => $this->programme->id, 'user_id' => $this->person()->id, 'answers' => ['q1' => 1]]);

        $this->actingAs($first)->get('/programme-survey/export')->assertForbidden();
        $this->actingAs($this->admin)->get('/programme-survey/results')->assertSee('href="/programme-survey/export"', false);
        $response = $this->get('/programme-survey/export')->assertOk();
        $this->assertStringContainsString('icrc-scodex-survey-results-2026-11-04.xlsx', $response->headers->get('content-disposition'));
        $book = $this->workbook($response);

        $this->assertSame(['Summary', 'Responses', 'Written answers'], $book->getSheetNames());
        $summary = $book->getSheetByName('Summary')->toArray(null, true, false);
        $this->assertStringContainsString('Responses: 2 of 3 active staff (67%)', $summary[1][0]);
        $this->assertSame(['No.', 'Section', 'Question', 'Answered', 'Average (out of 5)', '1 Poor', '2 Fair', '3 Good', '4 Very good', '5 Excellent'], $summary[4]);
        $this->assertEquals([1, 'The programme overall', 'Overall, how would you rate SCODEX 2026?', 2, 3.5, 0, 1, 0, 0, 1], [$summary[5][0], $summary[5][1], $summary[5][2], $summary[5][3], $summary[5][4], ...array_slice($summary[5], 5)]);
        $choices = collect($summary)->filter(fn ($row) => $row[0] === 9)->map(fn ($row) => [$row[4], $row[5]])->values()->all();
        $this->assertSame([['Too basic', 1], ['About right', 1], ['Too advanced', 0]], $choices);

        $responses = $book->getSheetByName('Responses')->toArray(null, true, false);
        $this->assertCount(3, $responses);
        $this->assertSame('1. Overall, how would you rate SCODEX 2026?', $responses[0][1]);
        $this->assertSame([1, 5], [$responses[1][0], $responses[1][1]]);
        $written = $book->getSheetByName('Written answers');
        $this->assertSame('=1+1 more field visits', $written->getCell('C4')->getValue());
        $everything = json_encode(collect($book->getAllSheets())->map(fn ($sheet) => $sheet->toArray(null, true, false)));
        $this->assertStringNotContainsString('Ngozi', $everything);
        $this->assertStringNotContainsString('Tunde', $everything);
    }

    public function test_managers_see_and_download_how_much_the_portal_was_used(): void
    {
        $staff = $this->person('staff', ['photo_path' => 'photos/a.png', 'gender' => 'male']);
        $this->person('staff');
        $this->person('facilitator');
        $day = ProgrammeDay::whereHas('week', fn ($q) => $q->where('programme_id', $this->programme->id))->orderBy('date')->firstOrFail();
        DailyAttendance::create(['programme_id' => $this->programme->id, 'programme_day_id' => $day->id, 'user_id' => $staff->id, 'status' => 'present', 'checked_in_at' => now(), 'signin_method' => 'scanner', 'attendance_date' => $day->date]);
        $quiz = Activity::create(['programme_id' => $this->programme->id, 'kind' => 'quiz', 'title' => 'Day 1', 'instructions' => 'Go', 'due_at' => now(), 'attempts' => 1, 'published' => true]);
        Question::create(['activity_id' => $quiz->id, 'prompt' => 'Q?', 'type' => 'single', 'options' => ['A', 'B'], 'correct_answer' => 'A', 'points' => 1]);
        Submission::create(['activity_id' => $quiz->id, 'user_id' => $staff->id, 'attempt' => 1, 'started_at' => now(), 'submitted_at' => now(), 'score' => 1, 'submission_reason' => 'time_up']);

        $this->actingAs($staff)->get('/reports?tab=usage')->assertForbidden();
        $this->actingAs($this->admin)->get('/reports?tab=usage')->assertOk()
            ->assertSee('class="card usage-section"', false)
            ->assertSeeInOrder(['Accounts and profiles', 'Staff enrolled in the programme', '2', 'Staff with a passport photograph', '1', 'Facilitator accounts', '1'])
            ->assertSeeInOrder(['Attendance and badges', 'Attendance records', '1', 'Signed in: Badge scanned at the venue', '1'])
            ->assertSeeInOrder(['Assessments', 'Assessments published', '1', 'Questions in those assessments', '1', 'Assessments sent by staff', '1', 'Sent automatically', '1'])
            ->assertSee('Assignments and presentations were mostly handled outside the portal.')
            ->assertSee('href="/reports/usage"', false);

        $book = $this->workbook($this->get('/reports/usage')->assertOk());
        $rows = collect($book->getActiveSheet()->toArray(null, true, false))->filter(fn ($row) => $row[0] !== null)->mapWithKeys(fn ($row) => [$row[0] => $row[1]]);
        $this->assertSame([2, 1, 1, 1], [$rows['Staff enrolled in the programme'], $rows['Attendance records'], $rows['Assessments sent by staff'], $rows['Sent automatically (time ran out or the assessment was left)']]);
        $this->actingAs($staff)->get('/reports/usage')->assertForbidden();
    }

    public function test_admins_download_every_table_without_secrets(): void
    {
        $staff = $this->person('staff', ['name' => 'Ada Export', 'gender' => 'female', 'phone' => '08000000000']);
        DailyAttendance::create(['programme_id' => $this->programme->id, 'programme_day_id' => ProgrammeDay::orderBy('date')->value('id'), 'user_id' => $staff->id, 'status' => 'present']);

        $this->actingAs($this->person('facilitator'))->get('/reports/data')->assertForbidden();
        $this->actingAs($this->admin)->get('/reports?tab=usage')->assertSee('href="/reports/data"', false);
        $response = $this->get('/reports/data')->assertOk()->assertHeader('content-type', 'application/zip');

        $zip = new \ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $users = $zip->getFromName('users.csv');
        $header = str_getcsv(strtok($users, "\n"));
        $this->assertContains('gender', $header);
        foreach (['password', 'remember_token', 'phone', 'profile', 'qr_code', 'print_code'] as $secret) {
            $this->assertNotContains($secret, $header);
        }
        $this->assertStringContainsString('Ada Export', $users);
        $this->assertStringNotContainsString('08000000000', $users);
        $this->assertCount(2, array_filter(explode("\n", $zip->getFromName('daily_attendance.csv'))));
        $this->assertStringContainsString('users: ', $zip->getFromName('README.txt'));
        $this->assertFalse($zip->getFromName('audit_logs.csv'));
        $zip->close();
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.data_export']);
    }
}
