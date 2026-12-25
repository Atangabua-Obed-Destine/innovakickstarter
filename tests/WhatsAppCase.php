<?php

namespace Tests;

use App\Enums\CurriculumStatus;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowTrack;
use App\Models\HelpRequest;
use App\Models\Track;
use App\Models\TrackCurriculumActivity;
use App\Models\TrackMilestone;
use App\Models\TrackOrientation;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppState;
use App\Services\CurriculumService;
use App\Services\WhatsApp\Notices;
use App\Services\WhatsApp\Outbox;
use App\Services\WhatsApp\Texts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/** A fellow, an admin, a lesson and a WhatsApp number that works, with Meta played by the test. */
abstract class WhatsAppCase extends TestCase
{
    use RefreshDatabase;

    protected User $fellow;
    protected User $admin;
    protected Track $track;
    protected TrackCurriculumActivity $lesson;

    /** What Meta answers next to a message; null: everything is fine. */
    protected ?array $refuse = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-16 09:00:00')); // Wednesday, 10:00 in Cameroon
        foreach (['fellow', 'admin', 'mentor', 'recruiter'] as $r) {
            Role::findOrCreate($r);
        }
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Team Admin', 'phone' => '677 00 00 01', 'profile_completed_at' => now()]);
        $this->admin->assignRole('admin');
        $this->track = Track::create(['name' => 'Data Science', 'slug' => 'data-science', 'category' => 'technical', 'description' => 'D.', 'is_active' => true]);
        $chapter = TrackMilestone::create(['track_id' => $this->track->id, 'title' => 'Chapter 1: First week', 'description' => 'W.', 'sequence_order' => 1, 'is_active' => true]);
        $this->lesson = TrackCurriculumActivity::create(['track_id' => $this->track->id, 'milestone_id' => $chapter->id, 'title' => 'Counting "sales"', 'description' => 'L.', 'type' => 'research',
            'career_capital_category' => 'technical', 'points' => 10, 'is_active' => true, 'is_required' => true, 'sequence_order' => 1]);
        $this->fellow = $this->person('Ada Lovelace', '677 12 34 56');

        config(['whatsapp.mode' => 'on', 'whatsapp.phone_number_id' => '111222333', 'whatsapp.account_id' => '444555666', 'whatsapp.token' => 'EAA' . str_repeat('x', 40), 'whatsapp.app_secret' => str_repeat('ab12', 8)]);
        WhatsAppState::write('texts', collect(Texts::ALL)->mapWithKeys(fn ($t) => [$t[1] => ['status' => 'APPROVED', 'category' => 'UTILITY']])->all());
        WhatsAppState::write('site', 'https://innovakickstarter.com');
        $n = 0;
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*/messages' => function ($request) use (&$n) {
            if (($request['status'] ?? null) === 'read') {
                return Http::response(['success' => true]);
            }

            return $this->refuse ? Http::response(['error' => $this->refuse], 400) : Http::response(['messages' => [['id' => 'wamid.' . ++$n]]]);
        }]);
    }

    protected function person(string $name, ?string $phone = null): User
    {
        $u = User::factory()->create(['profile_completed_at' => now(), 'role' => 'fellow', 'name' => $name, 'phone' => $phone, 'is_active' => true]);
        $u->assignRole('fellow');
        FellowTrack::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'status' => 'approved', 'is_primary' => true, 'score' => 0, 'tier' => 'rookie', 'started_at' => now()->subWeeks(5)]);
        TrackOrientation::create(['fellow_id' => $u->id, 'track_id' => $this->track->id, 'completed_at' => now()->subWeeks(5)]);

        return $u;
    }

    protected function agree(User $who, ?bool $evening = null): WhatsAppContact
    {
        return app(Notices::class)->agree($who, 'window', $evening);
    }

    protected function work(string $title = 'Counting "sales"'): FellowCurriculumProgress
    {
        $lesson = $title === $this->lesson->title ? $this->lesson : $this->lesson->replicate()->fill(['title' => $title]);
        $lesson->save();

        return FellowCurriculumProgress::create(['fellow_id' => $this->fellow->id, 'curriculum_activity_id' => $lesson->id, 'status' => CurriculumStatus::UNDER_REVIEW, 'submitted_at' => now()]);
    }

    protected function review(FellowCurriculumProgress $work, string $decision = 'reject'): void
    {
        app(CurriculumService::class)->reviewSubmission($this->admin, $work->id, $decision, ['notes' => 'Please name the source of your numbers and send it again.', 'rubric_scores' => []]);
    }

    protected function help(User $who, string $words = 'My numbers do not add up, what now?'): HelpRequest
    {
        return HelpRequest::create(['fellow_id' => $who->id, 'track_id' => $this->track->id, 'question' => $words, 'status' => 'open']);
    }

    /** Some minutes later the sender runs. */
    protected function send(int $minutes = 11): array
    {
        $this->travel($minutes)->minutes();
        $this->app->forgetScopedInstances();

        return app(Outbox::class)->run();
    }

    /** The messages that went to Meta, without the blue ticks. */
    protected function gone(): array
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), '/messages') && $r->method() === 'POST' && ($r['status'] ?? null) !== 'read')->map(fn ($p) => $p[0]->data())->values()->all();
    }

    /** A packet from Meta, signed as Meta does it. */
    protected function meta(array $value, string $field = 'messages', ?string $secret = null)
    {
        $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '444555666', 'changes' => [['field' => $field, 'value' => $value]]]]]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $raw, $secret ?? config('whatsapp.app_secret')), 'CONTENT_TYPE' => 'application/json'], $raw);
    }

    protected function writes(string $from, string $words, string $id = 'wamid.in1', array $more = [])
    {
        return $this->meta(['metadata' => ['phone_number_id' => '111222333'], 'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Ada L']]],
            'messages' => [$more + ['from' => $from, 'id' => $id, 'timestamp' => (string) now()->timestamp] + ($more ? [] : ['type' => 'text', 'text' => ['body' => $words]])]]);
    }

    protected function report(string $wamid, string $status, array $more = [])
    {
        return $this->meta(['metadata' => ['phone_number_id' => '111222333'], 'statuses' => [$more + ['id' => $wamid, 'status' => $status, 'timestamp' => (string) now()->timestamp]]]);
    }
}
