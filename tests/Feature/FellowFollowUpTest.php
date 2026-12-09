<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowNote;
use App\Models\FellowSanction;
use App\Models\FellowTrack;
use App\Models\Notification;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Admin follow-up of fellows: the fellow page, notes and follow-ups, pop-up messages, the sanctions ladder. */
class FellowFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $fellow;
    protected User $other;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        // EnsureInternshipApproved's overdue-fee SQL is MySQL-only (as in the other fellow tests).
        $this->withoutMiddleware([\App\Http\Middleware\EnsureProfileCompleted::class, \App\Http\Middleware\EnsureInternshipApproved::class]);
        Http::preventStrayRequests();
        Role::findOrCreate('fellow');
        Role::findOrCreate('admin');
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Team Admin']);
        $this->admin->assignRole('admin');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $m = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Welcome', 'description' => 'W.', 'sequence_order' => 1]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $m->id, 'title' => 'First lesson', 'description' => 'L.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        $this->fellow = $this->makeFellow('Ada Lovelace');
        $this->other = $this->makeFellow('Grace Hopper');
    }

    /** Check page text without PHPUnit diffing a whole HTML page on failure (that takes minutes). */
    protected function has($response, string ...$texts)
    {
        $html = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5);
        foreach ($texts as $t) {
            $this->assertTrue(str_contains($html, $t), "Page does not contain: {$t}");
        }

        return $response;
    }

    protected function hasNot($response, string ...$texts)
    {
        $html = html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5);
        foreach ($texts as $t) {
            $this->assertFalse(str_contains($html, $t), "Page should not contain: {$t}");
        }

        return $response;
    }

    protected function makeFellow(string $name): User
    {
        $u = User::factory()->create(['role' => 'fellow', 'name' => $name]);
        $u->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(2)]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(2)]);
        FellowCurriculumProgress::create(['fellow_id' => $u->id, 'curriculum_activity_id' => $this->lesson->id, 'status' => CurriculumStatus::AVAILABLE]);

        return $u;
    }

    public function test_fellow_page_shows_their_route_work_and_what_needs_attention(): void
    {
        FellowCurriculumProgress::where('fellow_id', $this->fellow->id)->update(['status' => CurriculumStatus::SUBMITTED->value, 'started_at' => now()->subDay(), 'submitted_at' => now()]);

        $this->has($this->actingAs($this->admin)->get(route('admin.fellows.show', $this->fellow))->assertOk(),
            'Ada Lovelace', '1. Welcome', '1 waiting review', 'First lesson', 'Review →', 'Notes & follow-ups');

        $this->has($this->actingAs($this->admin)->get(route('admin.fellows.index', ['sort' => 'active']))->assertOk(), 'Ada Lovelace', '1 waiting review');
        $this->has($this->actingAs($this->admin)->get(route('admin.fellows.index', ['status' => 'quiet']))->assertOk(), 'Grace Hopper');
    }

    public function test_note_with_a_follow_up_date_shows_on_the_follow_up_page_until_done(): void
    {
        $this->actingAs($this->admin)->post(route('admin.fellows.notes.store', $this->fellow), ['body' => 'Called her, no internet this week.', 'follow_up_on' => today()->toDateString()])
            ->assertSessionHas('success');
        $note = FellowNote::firstOrFail();

        $this->has($this->actingAs($this->admin)->get(route('admin.follow-up.index'))->assertOk(), 'Called her, no internet this week.', 'Due now');
        $this->hasNot($this->has($this->actingAs($this->admin)->get(route('admin.fellows.index', ['status' => 'follow_up'])), 'Ada Lovelace'), 'Grace Hopper');

        $this->actingAs($this->admin)->post(route('admin.notes.done', $note), ['outcome' => 'She is back online.'])->assertSessionHas('success');
        $this->assertNotNull($note->fresh()->follow_up_done_at);
        $this->assertDatabaseHas('fellow_notes', ['fellow_id' => $this->fellow->id, 'body' => 'Follow-up done: She is back online.']);
        $this->assertSame(0, FellowNote::openFollowUps()->count());
    }

    public function test_pop_up_message_to_a_track_with_read_receipts(): void
    {
        $this->actingAs($this->admin)->post(route('admin.follow-up.send'), [
            'audience' => 'track', 'audience_id' => $this->track->id, 'title' => 'Workshop on Saturday', 'body' => 'Join us at 10:00 for the SQL workshop.',
        ])->assertRedirect();
        $a = Announcement::firstOrFail();
        $this->assertSame(2, $a->recipients()->count());
        $this->assertSame(2, Notification::where('title', '💬 Workshop on Saturday')->count());

        // The fellow sees it as a pop-up on their next page; opening it marks it seen.
        $this->actingAs($this->fellow)->get(route('notifications.index'))->assertOk()->assertSee('Workshop on Saturday')->assertSee("I've read this", false);
        $r = AnnouncementRecipient::where('user_id', $this->fellow->id)->firstOrFail();
        $this->assertNotNull($r->fresh()->seen_at);

        // Another fellow cannot acknowledge it for them.
        $this->actingAs($this->other)->postJson(route('announcements.acknowledge', $r))->assertForbidden();

        $this->actingAs($this->fellow)->postJson(route('announcements.acknowledge', $r))->assertOk();
        $this->assertNotNull($r->fresh()->acknowledged_at);
        $this->actingAs($this->fellow)->get(route('notifications.index'))->assertDontSee("I've read this", false);

        $this->actingAs($this->admin)->get(route('admin.follow-up.message', $a))->assertOk()->assertSee('Ada Lovelace')->assertSee('Not yet');
    }

    public function test_admin_signed_in_as_the_fellow_does_not_see_or_tick_their_pop_up(): void
    {
        app(\App\Services\AnnouncementService::class)->send($this->admin, 'fellow', (string) $this->fellow->id, 'Please call us', 'We tried to reach you twice.');
        $r = AnnouncementRecipient::firstOrFail();

        $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => $this->admin->id])
            ->get(route('notifications.index'))->assertOk()->assertDontSee("I've read this", false);
        $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => $this->admin->id])
            ->postJson(route('announcements.acknowledge', $r))->assertOk();
        $this->assertNull($r->fresh()->acknowledged_at);
        $this->assertNull($r->fresh()->seen_at);
    }

    public function test_warning_is_recorded_and_pops_up_for_the_fellow(): void
    {
        $this->actingAs($this->admin)->post(route('admin.fellows.sanctions.store', $this->fellow), [
            'level' => 'warning', 'reason' => 'Submitted a classmate\'s notebook as your own.',
        ])->assertSessionHas('success');

        $s = FellowSanction::firstOrFail();
        $this->assertSame('warning', $s->level);
        $this->assertNotNull($s->announcement_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sanction_warning', 'admin_id' => $this->admin->id]);
        $this->has($this->actingAs($this->fellow)->get(route('notifications.index')), 'Formal warning from the team', "classmate's notebook");
        $this->hasNot($this->has($this->actingAs($this->admin)->get(route('admin.fellows.index', ['status' => 'warned'])), 'Ada Lovelace'), 'Grace Hopper');
    }

    public function test_progress_hold_blocks_starting_work_until_lifted(): void
    {
        $this->actingAs($this->admin)->post(route('admin.fellows.sanctions.store', $this->fellow), [
            'level' => 'hold', 'reason' => 'Three projects copied from the internet.', 'ends_on' => today()->addWeek()->toDateString(),
        ])->assertSessionHas('success');

        $this->actingAs($this->fellow)->post(route('curriculum.activity.start', $this->lesson))
            ->assertRedirect(route('dashboard'))->assertSessionHas('error', fn ($m) => str_contains($m, 'Three projects copied'));
        $this->actingAs($this->fellow)->post(route('curriculum.activity.start', $this->lesson), [], ['Accept' => 'application/json'])->assertStatus(423);

        $s = FellowSanction::firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.sanctions.lift', $s), ['lift_reason' => 'Redid the work honestly.'])->assertSessionHas('success');
        $this->assertNotNull($s->fresh()->lifted_at);
        $this->actingAs($this->fellow)->post(route('curriculum.activity.start', $this->lesson))->assertSessionMissing('error');
        $this->assertTrue(Notification::where('user_id', $this->fellow->id)->where('title', 'like', '%Progress hold lifted%')->exists());
    }

    public function test_suspension_signs_the_fellow_out_at_once_and_ends_on_its_date(): void
    {
        $this->actingAs($this->admin)->post(route('admin.fellows.sanctions.store', $this->fellow), [
            'level' => 'suspension', 'reason' => 'Abusive messages to a classmate.', 'ends_on' => today()->addDays(3)->toDateString(),
        ])->assertSessionHas('success');
        $this->assertNotNull($this->fellow->fresh()->suspended_at);

        // An open session is ended on the very next request, with the reason.
        $this->actingAs($this->fellow->fresh())->get(route('notifications.index'))
            ->assertRedirect(route('login'))->assertSessionHasErrors(['email' => 'Your account is suspended until ' . today()->addDays(3)->endOfDay()->format('j M Y, H:i') . '. Reason: Abusive messages to a classmate.. Contact the I-NNOVA team if you need to talk about it.']);
        $this->assertGuest();

        // Signing in is refused with the reason too.
        $this->post(route('login'), ['email' => $this->fellow->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // After the end date the account works again by itself.
        $this->travel(4)->days();
        $this->actingAs($this->fellow->fresh())->get(route('notifications.index'))->assertOk();
        $this->assertNull($this->fellow->fresh()->suspended_at);
    }

    public function test_switching_off_needs_a_reason_signs_out_and_can_be_undone(): void
    {
        $this->actingAs($this->admin)->post(route('admin.fellows.toggle-status', $this->fellow), [])->assertSessionHasErrors('reason');
        $this->assertTrue($this->fellow->fresh()->is_active);

        $this->actingAs($this->admin)->post(route('admin.fellows.toggle-status', $this->fellow), ['reason' => 'Left the programme for a full-time job.'])->assertSessionHas('success');
        $this->assertFalse($this->fellow->fresh()->is_active);
        $this->assertDatabaseHas('fellow_sanctions', ['fellow_id' => $this->fellow->id, 'level' => 'removal', 'lifted_at' => null]);
        $this->actingAs($this->fellow->fresh())->get(route('notifications.index'))->assertRedirect(route('login'));

        $this->actingAs($this->admin)->post(route('admin.fellows.toggle-status', $this->fellow))->assertSessionHas('success');
        $this->assertTrue($this->fellow->fresh()->is_active);
        $this->assertNotNull(FellowSanction::where('level', 'removal')->first()->lifted_at);
    }

    public function test_notifications_page_marks_them_read(): void
    {
        Notification::send($this->fellow, Notification::TYPE_SYSTEM_ANNOUNCEMENT, 'Hello', 'Body');
        $this->assertSame(1, $this->fellow->unreadNotifications()->count());
        $this->actingAs($this->fellow)->get(route('notifications.index'))->assertOk()->assertSee('Hello');
        $this->assertSame(0, $this->fellow->unreadNotifications()->count());
    }
}
