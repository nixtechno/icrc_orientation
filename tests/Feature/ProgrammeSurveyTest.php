<?php

namespace Tests\Feature;

use App\Models\{Programme, ProgrammeSurvey, User};
use App\Services\TimetableImporter;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgrammeSurveyTest extends TestCase
{
    use RefreshDatabase;

    private Programme $programme;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp(); app(TimetableImporter::class)->run();
        ProgrammeSurvey::$ready = null;
        $this->programme = Programme::first();
        $this->travelTo(Carbon::parse('2026-11-02 18:00', $this->programme->timezone));
        $this->admin = $this->person('admin');
        $this->staff = $this->person('staff', ['gender' => 'female', 'photo_path' => 'photos/staff.png']);
    }

    private function person(string $role = 'staff', array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role, 'active' => true]);
        $user->forceFill($extra)->save();
        $user->programmes()->attach($this->programme->id);

        return $user;
    }

    private function open(): void
    {
        $this->programme->update(['settings' => [...($this->programme->fresh()->settings ?? []), 'survey' => ['enabled' => true, 'opens_at' => '2026-11-02 17:00']]]);
    }

    private function answers(array $overrides = []): array
    {
        $answers = collect(ProgrammeSurvey::questions())->map(fn ($q) => match ($q['type']) {
            'rating' => 4, 'choice' => $q['options'][1], default => 'The field visits.',
        })->all();

        return [...$answers, ...$overrides];
    }

    public function test_admins_set_when_the_survey_pops_up_for_staff(): void
    {
        $this->actingAs($this->staff)->get('/dashboard')->assertOk()->assertDontSee('data-survey-dialog', false);
        $this->post('/settings/tools/survey', ['enabled' => 1, 'date' => '2026-11-02', 'time' => '18:30'])->assertForbidden();

        $this->actingAs($this->admin)->get('/settings?tab=tools')->assertOk()
            ->assertSeeInOrder(['End-of-programme survey', 'cannot be closed until it is sent', 'Off. Staff cannot see the survey.', '0 responses so far.', 'Save survey schedule']);
        $this->post('/settings/tools/survey', ['enabled' => 1, 'date' => '2026-11-02', 'time' => 'late'])->assertSessionHasErrors('time');

        // More than a day ahead: nothing on the page yet.
        $this->post('/settings/tools/survey', ['enabled' => 1, 'date' => '2026-11-05', 'time' => '09:00'])
            ->assertSessionHas('success', 'The end-of-programme survey opens for staff on Thursday 5 November 2026 at 09:00.');
        $this->assertSame(['enabled' => true, 'opens_at' => '2026-11-05 09:00'], $this->programme->fresh()->settings['survey']);
        $this->get('/settings?tab=tools')->assertSee('Scheduled to open on Thursday 5 November 2026 at 09:00.');
        $this->actingAs($this->staff)->get('/dashboard')->assertDontSee('data-survey-dialog', false);

        // Later today: the page carries the popup and opens it at the time; answers are refused until then.
        $this->actingAs($this->admin)->post('/settings/tools/survey', ['enabled' => 1, 'date' => '2026-11-02', 'time' => '18:30'])->assertSessionHas('success');
        $this->actingAs($this->staff)->get('/dashboard')->assertOk()
            ->assertSee('data-survey-dialog data-opens-at="'.Carbon::parse('2026-11-02 18:30', $this->programme->timezone)->toIso8601String().'"', false)
            ->assertSeeInOrder(['End-of-programme survey', 'How was SCODEX 2026?', 'saved as you go', 'Estimated completion time: 8 minutes', 'The programme overall', 'Overall, how would you rate SCODEX 2026?', 'In your own words', 'Any other comments?', 'This is optional.', 'Send my answers']);
        $this->postJson('/programme-survey/progress', ['answers' => ['q1' => 4]])->assertStatus(422);
        $this->post('/programme-survey', $this->answers())->assertStatus(422);

        $this->travelTo(Carbon::parse('2026-11-02 18:30', $this->programme->timezone));
        $this->postJson('/programme-survey/progress', ['answers' => ['q1' => 4]])->assertOk()->assertExactJson(['answered' => 1, 'of' => 30]);

        // Switched off: gone, and nothing more is saved.
        $this->actingAs($this->admin)->post('/settings/tools/survey', ['date' => '2026-11-01', 'time' => '09:00'])
            ->assertSessionHas('success', 'The end-of-programme survey is switched off. Staff cannot see it.');
        $this->actingAs($this->staff)->get('/dashboard')->assertDontSee('data-survey-dialog', false);
        $this->postJson('/programme-survey/progress', ['answers' => ['q2' => 4]])->assertStatus(422);
        $this->actingAs($this->person('facilitator', ['permissions' => ['reports']]))->post('/settings/tools/survey', ['enabled' => 1, 'date' => '2026-11-01', 'time' => '09:00'])->assertForbidden();

        // Only staff in the programme get it.
        $this->open();
        $this->actingAs($this->admin)->get('/dashboard')->assertDontSee('data-survey-dialog', false);
        $this->postJson('/programme-survey/progress', ['answers' => ['q1' => 4]])->assertStatus(422);
    }

    public function test_answers_are_saved_as_staff_go_and_come_back_on_any_device(): void
    {
        $this->open();
        $this->actingAs($this->staff)->postJson('/programme-survey/progress', ['answers' => ['q1' => 4, 'q9' => 'Too basic', 'q12' => 9, 'q28' => '  Field visits. ', 'nope' => 1]])
            ->assertOk()->assertExactJson(['answered' => 3, 'of' => 30]);
        $this->postJson('/programme-survey/progress', ['answers' => ['q2' => '5', 'q9' => 'About right', 'q28' => '']])->assertExactJson(['answered' => 3, 'of' => 30]);
        $this->postJson('/programme-survey/progress', ['answers' => 'q1'])->assertStatus(422);
        $draft = ProgrammeSurvey::sole();
        $this->assertNull($draft->submitted_at);
        $this->assertSame(['q1' => 4, 'q9' => 'About right', 'q2' => 5], $draft->answers);

        // A fresh page (another device) starts with those answers filled in, and the survey still pops up.
        $this->get('/dashboard')->assertOk()->assertSee('data-survey-dialog', false)
            ->assertSee('id="survey-q1-4" name="q1" value="4" checked', false)->assertSee('id="survey-q2-5" name="q2" value="5" checked', false)
            ->assertSee('value="About right" checked', false)->assertDontSee('value="Too basic" checked', false);

        // A started survey is not a response yet.
        $this->actingAs($this->admin)->get('/programme-survey/results')->assertOk()
            ->assertSeeInOrder(['Responses', '0', 'of 1 active staff', 'Still to answer (1)'])->assertSee('<small>started</small>', false);
    }

    public function test_staff_send_the_survey_once_with_every_required_answer(): void
    {
        $this->open();
        $this->actingAs($this->staff)->postJson('/programme-survey/progress', ['answers' => ['q1' => 2]])->assertOk();
        $this->from('/dashboard')->post('/programme-survey', $this->answers(['q1' => '', 'q9' => 'Far too hard', 'q12' => 7, 'q28' => '']))
            ->assertRedirect('/dashboard')->assertSessionHasErrors(['q1' => 'Answer question 1.', 'q9', 'q12', 'q28' => 'Answer question 28.']);
        $this->assertNull(ProgrammeSurvey::sole()->submitted_at);
        $this->get('/dashboard')->assertSee('data-server-error', false)->assertSee('Answer question 28.');

        $this->from('/timetable')->post('/programme-survey', $this->answers(['q3' => 5, 'q28' => '  The field visits.  ', 'q30' => '']))
            ->assertRedirect('/timetable')->assertSessionHas('success', 'Thank you. Your feedback on SCODEX 2026 has been recorded.');
        $response = ProgrammeSurvey::sole();
        $this->assertNotNull($response->submitted_at);
        $this->assertSame([$this->staff->id, 5, 4, 'About right', 'The field visits.', null], [$response->user_id, $response->answers['q3'], $response->answers['q1'], $response->answers['q9'], $response->answers['q28'], $response->answers['q30']]);
        $this->assertCount(30, $response->answers);

        $this->post('/programme-survey', $this->answers())->assertStatus(422);
        $this->postJson('/programme-survey/progress', ['answers' => ['q1' => 1]])->assertStatus(422);
        $this->assertSame(4, ProgrammeSurvey::sole()->answers['q1']);
        $this->get('/dashboard')->assertOk()->assertDontSee('data-survey-dialog', false);
    }

    public function test_managers_see_the_results_without_names_and_who_is_still_to_answer(): void
    {
        $this->open();
        $this->person('staff', ['name' => 'Bola Waiting']);
        $this->actingAs($this->staff)->post('/programme-survey', $this->answers(['q1' => 5, 'q9' => 'Too basic', 'q29' => 'More group work.']))->assertRedirect();
        $second = $this->person('staff', ['name' => 'Chika Answered']);
        $this->actingAs($second)->post('/programme-survey', $this->answers(['q1' => 2]))->assertRedirect();

        $this->actingAs($this->staff)->get('/programme-survey/results')->assertForbidden();
        $this->actingAs($this->admin)->get('/programme-survey/results')->assertOk()
            ->assertSeeInOrder(['End-of-programme survey', 'Open since Monday 2 November 2026, 17:00.', 'Responses', '2', 'of 3 active staff', '67%', '1 still to answer'])
            ->assertSeeInOrder(['Overall, how would you rate SCODEX 2026?', '3.5'], false)
            ->assertSeeInOrder(['Too basic', '1', 'About right', '1', 'Too advanced', '0'])
            ->assertSee('More group work.')
            ->assertSeeInOrder(['Still to answer (1)', 'Bola Waiting'])
            ->assertDontSee('Chika Answered')->assertDontSee('<small>started</small>', false);
        $this->get('/reports')->assertOk()->assertSee('href="/programme-survey/results"', false);
    }

    public function test_staff_are_asked_to_add_a_missing_photo_or_gender(): void
    {
        $staff = $this->person('staff');
        $this->actingAs($staff)->get('/dashboard')->assertOk()
            ->assertSee('Please complete your profile.')->assertSee('Add your passport photograph and gender so your records are complete.')->assertSee('href="/profile"', false)
            ->assertDontSee('report card');
        $this->get('/profile')->assertOk()->assertDontSee('Please complete your profile.');

        $staff->forceFill(['gender' => 'male'])->save();
        $this->get('/dashboard')->assertSee('Add your passport photograph so')->assertDontSee('photograph and gender');
        $staff->forceFill(['gender' => null, 'photo_path' => 'photos/x.png'])->save();
        $this->get('/dashboard')->assertSee('Add your gender so');

        $this->actingAs($this->staff)->get('/dashboard')->assertOk()->assertDontSee('Please complete your profile.');
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertDontSee('Please complete your profile.');
    }
}
