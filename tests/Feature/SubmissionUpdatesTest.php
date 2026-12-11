<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\CurriculumSubmissionUpdate;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Fellows see what they submitted and can send an update to approved work.
 * The approved version and its points stay until a reviewer accepts the update;
 * an accepted update can raise the points, never lower them.
 */
class SubmissionUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected User $admin;
    protected Track $track;
    protected TrackCurriculumActivity $activity;
    protected FellowCurriculumProgress $progress;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class, \App\Http\Middleware\ResolveActiveTrack::class]);

        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->admin->assignRole('admin');
        $this->fellow = User::factory()->create(['role' => 'fellow', 'profile_completed_at' => now(), 'onboarding_completed_at' => now()]);
        $this->fellow->assignRole('fellow');

        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'Data.', 'is_active' => true]);
        FellowTrack::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true,
            'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subDays(30)]);
        $milestone = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Pandas', 'description' => 'DataFrames.', 'sequence_order' => 1]);
        $this->activity = TrackCurriculumActivity::create([
            'track_id' => $this->track->id, 'milestone_id' => $milestone->id, 'title' => 'GroupBy: Aggregating Data',
            'description' => 'Aggregate sales by region.', 'type' => 'research', 'career_capital_category' => 'technical',
            'points' => 20, 'is_active' => true, 'sequence_order' => 1, 'deadline_days' => 3, 'grace_period_days' => 1, 'late_penalty_percent' => 15,
        ]);

        Storage::put('curriculum-evidence/' . $this->fellow->id . '/first.pdf', 'first version');
        $this->progress = FellowCurriculumProgress::create([
            'fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $this->activity->id, 'status' => CurriculumStatus::COMPLETED,
            'evidence' => ['evidence_url' => 'https://github.com/fellow/groupby-v1', 'evidence_text' => 'My first analysis.', 'evidence_files' => ['curriculum-evidence/' . $this->fellow->id . '/first.pdf'],
                'ai_assistance' => ['used' => false]],
            'submission_notes' => 'I grouped by region.', 'submitted_at' => now()->subDays(2), 'completed_at' => now()->subDay(),
            'points_awarded' => 12, 'score_awarded' => 60, 'review_notes' => 'Good, but add a chart of the totals.',
            'reviewer_id' => $this->admin->id, 'reviewed_at' => now()->subDay(),
        ]);
    }

    protected function sendUpdate(array $data = [])
    {
        return $this->actingAs($this->fellow)->post(route('curriculum.submit', $this->progress), $data + [
            'evidence_url' => 'https://github.com/fellow/groupby-v2',
            'evidence_text' => 'Now with a chart of the totals.',
            'reflection' => 'Added the chart the reviewer asked for.',
            'ai_used' => 'no',
            'keep_files' => '1',
        ]);
    }

    public function test_the_fellow_sees_what_they_submitted_and_can_update_approved_work(): void
    {
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->activity))
            ->assertOk()
            ->assertSee('What you submitted')
            ->assertSee('https://github.com/fellow/groupby-v1')
            ->assertSee('My first analysis.')
            ->assertSee('first.pdf')
            ->assertSee('Good, but add a chart of the totals.')
            ->assertSee(route('curriculum.submit.form', $this->progress), false);

        $this->get(route('curriculum.submit.form', $this->progress))
            ->assertOk()
            ->assertSee('Send my update for review')
            ->assertSee('https://github.com/fellow/groupby-v1')
            ->assertSee('Keep the files I sent last time');
    }

    public function test_an_update_waits_for_review_and_the_approved_work_and_points_stay(): void
    {
        $this->sendUpdate(['evidence_files' => [UploadedFile::fake()->create('chart.png', 10, 'image/png')]])
            ->assertRedirect()->assertSessionHas('success');

        $progress = $this->progress->fresh();
        $this->assertSame(CurriculumStatus::COMPLETED, $progress->status);
        $this->assertSame(12, $progress->points_awarded);
        $this->assertSame('https://github.com/fellow/groupby-v1', $progress->evidence_url);

        $update = CurriculumSubmissionUpdate::sole();
        $this->assertTrue($update->isPending());
        $this->assertSame('https://github.com/fellow/groupby-v2', $update->evidence_url);
        $this->assertCount(2, $update->evidence_files, 'the kept file plus the new upload');
        $this->assertSame(12, $update->previous_points);

        // Only one update at a time.
        $this->get(route('curriculum.submit.form', $this->progress))->assertRedirect();
        $this->sendUpdate()->assertRedirect();
        $this->assertSame(1, CurriculumSubmissionUpdate::count());

        $this->get(route('curriculum.activity.show', $this->activity))->assertOk()->assertSee('groupby-v2')->assertSee('groupby-v1');
    }

    public function test_dropping_the_old_files(): void
    {
        $this->sendUpdate(['keep_files' => '0']);

        $this->assertSame([], array_values((array) CurriculumSubmissionUpdate::sole()->evidence_files));
    }

    public function test_accepting_an_update_replaces_the_work_and_raises_the_points(): void
    {
        $this->sendUpdate();
        $update = CurriculumSubmissionUpdate::sole();

        $this->actingAs($this->admin)->get(route('admin.curriculum.reviews'))->assertOk()->assertSee('Updates to approved work (1)');
        $this->get(route('admin.curriculum.updates.show', $update))->assertOk()->assertSee('groupby-v2')->assertSee('groupby-v1');

        $this->post(route('admin.curriculum.updates.process', $update), ['decision' => 'accept', 'points' => 20, 'feedback' => 'Great chart.'])
            ->assertRedirect(route('admin.curriculum.reviews'));

        $progress = $this->progress->fresh();
        $this->assertSame(20, $progress->points_awarded);
        $this->assertSame('https://github.com/fellow/groupby-v2', $progress->evidence_url);
        $this->assertSame('Great chart.', $progress->review_notes);
        $this->assertSame(CurriculumStatus::COMPLETED, $progress->status);
        $this->assertSame(CurriculumSubmissionUpdate::ACCEPTED, $update->fresh()->status);
        $this->assertDatabaseHas('notifications', ['user_id' => $this->fellow->id, 'title' => 'Update accepted: GroupBy: Aggregating Data']);

        // The replaced version stays in the fellow's history.
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->activity))->assertOk()->assertSee('groupby-v1');
    }

    public function test_an_accepted_update_never_lowers_the_points_or_goes_over_the_activity_value(): void
    {
        $this->sendUpdate();
        $update = CurriculumSubmissionUpdate::sole();

        $this->actingAs($this->admin)->post(route('admin.curriculum.updates.process', $update), ['decision' => 'accept', 'points' => 50])
            ->assertSessionHasErrors('points');
        $this->post(route('admin.curriculum.updates.process', $update), ['decision' => 'accept', 'points' => 5]);

        $this->assertSame(12, $this->progress->fresh()->points_awarded);
        $this->assertSame(60, $this->progress->fresh()->score_awarded);
    }

    public function test_declining_keeps_the_approved_work_and_needs_feedback(): void
    {
        $this->sendUpdate();
        $update = CurriculumSubmissionUpdate::sole();

        $this->actingAs($this->admin)->post(route('admin.curriculum.updates.process', $update), ['decision' => 'decline'])
            ->assertSessionHasErrors('feedback');
        $this->post(route('admin.curriculum.updates.process', $update), ['decision' => 'decline', 'feedback' => 'The chart is missing labels.'])
            ->assertRedirect(route('admin.curriculum.reviews'));

        $progress = $this->progress->fresh();
        $this->assertSame(12, $progress->points_awarded);
        $this->assertSame('https://github.com/fellow/groupby-v1', $progress->evidence_url);
        $this->assertSame(CurriculumSubmissionUpdate::DECLINED, $update->fresh()->status);

        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $this->activity))->assertOk()->assertSee('The chart is missing labels.');
        // The fellow can try again.
        $this->sendUpdate()->assertSessionHas('success');
        $this->assertSame(1, CurriculumSubmissionUpdate::pending()->count());
    }

    public function test_submitted_files_open_only_for_their_fellow_and_admins(): void
    {
        $url = route('curriculum.evidence.file', ['progress', $this->progress->id, 0]);

        $this->actingAs($this->fellow)->get($url)->assertOk();
        $this->actingAs($this->admin)->get(route('admin.curriculum.evidence.file', ['progress', $this->progress->id, 0]))->assertOk();

        $other = User::factory()->create(['role' => 'fellow']);
        $other->assignRole('fellow');
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($this->fellow)->get(route('curriculum.evidence.file', ['progress', $this->progress->id, 3]))->assertNotFound();

        // Files from before uploads moved to the bucket are on the public disk.
        Storage::fake('public');
        Storage::disk('public')->put('curriculum-evidence/old.pdf', 'old');
        $this->progress->update(['evidence' => ['evidence_files' => ['curriculum-evidence/old.pdf']]]);
        $this->actingAs($this->fellow)->get($url)->assertOk();
    }

    public function test_mock_interview_activities_cannot_be_updated(): void
    {
        $this->activity->update(['type' => 'mock_interview', 'career_capital_category' => 'interview',
            'interview_config' => ['mode' => 'ai', 'type' => 'mock_interview', 'count' => 1, 'min_score' => 70]]);

        $this->actingAs($this->fellow)->get(route('curriculum.submit.form', $this->progress))->assertRedirect();
        $this->sendUpdate();
        $this->assertSame(0, CurriculumSubmissionUpdate::count());
    }
}
