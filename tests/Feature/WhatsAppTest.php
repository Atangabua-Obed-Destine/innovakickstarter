<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Fee;
use App\Models\FellowPrompt;
use App\Models\HelpRequest;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\AnnouncementService;
use App\Services\CurriculumService;
use App\Services\HelpService;
use App\Services\WhatsApp\Notices;
use App\Services\WhatsApp\Outbox;
use App\Services\WhatsApp\Setup;
use App\Services\WhatsApp\Texts;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\WhatsAppCase;

/** Notices on WhatsApp: who gets them, when not, what comes back, and how the team connects it. */
class WhatsAppTest extends WhatsAppCase
{
    // ---- the texts -------------------------------------------------------------------------------------------------

    public function test_every_text_follows_the_rules_of_meta(): void
    {
        $names = [];
        foreach (Texts::ALL as $kind => [$group, $name, $text, $examples, $button]) {
            $this->assertArrayHasKey($group, Texts::GROUPS, $kind);
            $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,100}$/', $name);
            $names[] = $name;
            $this->assertDoesNotMatchRegularExpression('/^\s*\{\{|\}\}\W*$/', $text, "{$kind} starts or ends with a value");
            preg_match_all('/\{\{(\d+)\}\}/', $text, $m);
            $this->assertSame(range(1, count($examples)), array_map('intval', $m[1]), "{$kind}: the values are not 1, 2, 3");
            $this->assertGreaterThan(3 * count($examples), str_word_count(preg_replace('/\{\{\d+\}\}/', '', $text)), "{$kind}: too few words for its values");
            $this->assertLessThanOrEqual(1024, mb_strlen($text));
            $this->assertLessThanOrEqual(25, mb_strlen($button));
            $this->assertStringNotContainsString("\n", $text);
            foreach (Texts::clean($examples) as $i => $e) {
                $this->assertSame($examples[$i], $e, "{$kind}: Meta would see another example than the real value");
            }
        }
        $this->assertSame($names, array_unique($names));
        $this->assertLessThanOrEqual(60, mb_strlen(Texts::FOOTER));
    }

    public function test_values_never_break_a_text(): void
    {
        $this->assertSame(["My 'best' (1) page", '-', 'two lines'], Texts::clean(['My "best" {1} page', '  ', "two\n  lines"]));
        $this->assertLessThanOrEqual(83, mb_strlen(Texts::clean([str_repeat('long ', 60)])[0]));
    }

    // ---- when something is sent, and when not ----------------------------------------------------------------------

    public function test_nothing_happens_while_it_is_off(): void
    {
        config(['whatsapp.mode' => 'off']);
        $this->agree($this->fellow);
        $this->review($this->work());
        $this->assertSame(0, WhatsAppMessage::count());
        $this->send();
        $this->assertSame([], $this->gone());
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_ACTIVITY_NEEDS_REVISION)->count(), 'the bell rings all the same');
        $this->actingAs($this->fellow)->get(route('profile.edit'))->assertOk()->assertDontSee('News on WhatsApp');
    }

    public function test_only_somebody_who_agreed_gets_a_message(): void
    {
        $this->review($this->work());
        $this->assertSame(0, WhatsAppMessage::count());

        $this->agree($this->fellow);
        $this->review($this->work('Drawing a chart'));
        $this->assertSame(1, WhatsAppMessage::count());
        $this->send(3);
        $this->assertSame([], $this->gone(), 'it waits, because the fellow may read it in the portal');
        $this->send();
        $sent = $this->gone();
        $this->assertCount(1, $sent);
        $this->assertSame('+237677123456', $sent[0]['to']);
        $this->assertSame('iks_work_back_1', $sent[0]['template']['name']);
        $this->assertSame(['Ada', 'Drawing a chart'], array_column($sent[0]['template']['components'][0]['parameters'], 'text'));
        $m = WhatsAppMessage::first();
        $this->assertSame($m->code, $sent[0]['template']['components'][1]['parameters'][0]['text']);
        $this->assertSame('sent', $m->status);
        $this->assertStringContainsString('Drawing a chart', $m->body);
        $this->send();
        $this->assertCount(1, $this->gone(), 'and never twice');
    }

    public function test_what_was_read_in_the_portal_is_not_sent(): void
    {
        $this->agree($this->fellow);
        $work = $this->work();
        $this->review($work);
        // They come to the lesson by themselves, not over the bell.
        $this->actingAs($this->fellow)->get(route('curriculum.activity.show', $work->curriculum_activity_id))->assertOk();
        $this->assertSame(0, Notification::where('user_id', $this->fellow->id)->unread()->count());
        $this->assertSame(['sent' => 0, 'skipped' => 1, 'failed' => 0], $this->send());
        $this->assertSame([], $this->gone());
        $this->assertSame('seen', WhatsAppMessage::first()->reason);
    }

    public function test_an_admin_who_looks_at_the_account_has_not_read_it_for_the_fellow(): void
    {
        $this->agree($this->fellow);
        $work = $this->work();
        $this->review($work);
        $note = Notification::where('user_id', $this->fellow->id)->first();
        $code = WhatsAppMessage::first()->code;
        $as = $this->actingAs($this->fellow)->withSession(['impersonate_original_id' => $this->admin->id]);
        $as->get(route('curriculum.activity.show', $work->curriculum_activity_id))->assertOk();
        $as->get(route('notifications.open', $note));
        $as->get("/w/{$code}");
        $this->assertFalse($note->fresh()->is_read);
        $as->post(route('portal.whatsapp'), ['answer' => 'yes', 'phone' => '677000000'])->assertForbidden();
        $this->assertNull(WhatsAppMessage::first()->opened_at);
    }

    public function test_nothing_goes_out_at_night(): void
    {
        $this->agree($this->fellow);
        $this->travelTo(Carbon::parse('2026-12-16 18:55:00')); // 19:55 in Cameroon
        $this->review($this->work());
        $this->send(); // 20:06
        $this->assertSame([], $this->gone());
        $m = WhatsAppMessage::first();
        $this->assertSame('waiting', $m->status);
        $this->assertSame('2026-12-17 06:00', $m->send_after->format('Y-m-d H:i')); // 7:00 in Cameroon
        $this->travelTo(Carbon::parse('2026-12-17 05:58:00'));
        app(Outbox::class)->run();
        $this->assertSame([], $this->gone());
        $this->travelTo(Carbon::parse('2026-12-17 06:01:00'));
        app(Outbox::class)->run();
        $this->assertCount(1, $this->gone());
    }

    public function test_several_reviews_become_one_message_and_people_get_one_message_a_minute(): void
    {
        $this->agree($this->fellow);
        foreach (['First page', 'Second page', 'Third page'] as $i => $title) {
            $this->review($this->work($title), $i === 1 ? 'approve' : 'reject');
        }
        app(HelpService::class)->answer($this->help($this->fellow), $this->admin, 'Sort the numbers first.');
        $this->send();
        $this->send(1);
        $sent = $this->gone();
        $this->assertSame(['iks_work_several_1', 'iks_answer_1'], array_map(fn ($s) => $s['template']['name'], $sent));
        $this->assertSame(['Ada', '3'], array_column($sent[0]['template']['components'][0]['parameters'], 'text'));
        $this->assertSame(['Ada', '16 December'], array_column($sent[1]['template']['components'][0]['parameters'], 'text'));
        $this->assertSame(2, WhatsAppMessage::where('reason', 'joined')->count());
    }

    public function test_a_decision_that_was_taken_back_is_not_sent(): void
    {
        $this->agree($this->fellow);
        $work = $this->work();
        $this->review($work);
        app(CurriculumService::class)->undoReview($work->id);
        $this->send();
        $this->assertSame([], $this->gone());
        $this->assertSame('replaced', WhatsAppMessage::first()->reason);
        $this->review($work->fresh(), 'approve');
        $this->send();
        $this->assertSame('iks_work_approved_1', $this->gone()[0]['template']['name']);
    }

    public function test_a_warning_never_shows_its_words(): void
    {
        $contact = $this->agree($this->fellow);
        $contact->update(['last_in_at' => now()]); // free writing would be possible
        app(AnnouncementService::class)->send($this->admin, 'fellow', (string) $this->fellow->id, 'Last warning', 'You copied this work.', Announcement::KIND_WARNING);
        $this->send();
        $all = json_encode($this->gone());
        $this->assertStringContainsString('you have a message from the I-NNOVA team', $all);
        $this->assertStringNotContainsString('copied', $all);
        $this->assertStringNotContainsString('warning', $all);
    }

    public function test_a_message_that_was_acknowledged_in_the_portal_is_not_sent(): void
    {
        $this->agree($this->fellow);
        $a = app(AnnouncementService::class)->send($this->admin, 'fellow', (string) $this->fellow->id, 'For Ada', 'Well written.');
        $this->actingAs($this->fellow)->post(route('announcements.acknowledge', $a->recipients()->first()));
        $this->send();
        $this->assertSame([], $this->gone());
    }

    public function test_test_mode_writes_only_to_the_team(): void
    {
        config(['whatsapp.mode' => 'test']);
        $this->agree($this->fellow);
        $this->agree($this->admin);
        $this->review($this->work());
        $this->actingAs($this->fellow)->postJson(route('help.store'), ['question' => 'I do not understand the second table.'])->assertOk();
        $this->send();
        $sent = $this->gone();
        $this->assertCount(1, $sent);
        $this->assertSame('+237677000001', $sent[0]['to']);
        $this->assertSame(['Team', 'Ada'], array_column($sent[0]['template']['components'][0]['parameters'], 'text'));
        $this->assertSame('team_only', WhatsAppMessage::where('user_id', $this->fellow->id)->first()->reason);
        $this->assertFalse(Notices::offered(), 'fellows are not asked during the test');
    }

    public function test_the_team_hears_nothing_when_somebody_answered_in_time(): void
    {
        $this->agree($this->admin);
        $this->actingAs($this->fellow)->postJson(route('help.store'), ['question' => 'I do not understand the second table.'])->assertOk();
        app(HelpService::class)->answer(HelpRequest::first(), $this->admin, 'It is the table of the shops.');
        $this->send();
        $this->assertSame([], $this->gone());
    }

    public function test_a_switched_off_group_and_a_closed_account_get_nothing(): void
    {
        $this->agree($this->fellow);
        WhatsAppState::write('notices', ['work' => false]);
        $this->review($this->work());
        $this->assertSame(0, WhatsAppMessage::count());
        WhatsAppState::forget('notices');
        $this->review($this->work('Second page'));
        $this->fellow->update(['is_active' => false]);
        $this->send();
        $this->assertSame([], $this->gone());
        $this->assertSame('closed', WhatsAppMessage::first()->reason);
    }

    // ---- what Meta answers -----------------------------------------------------------------------------------------

    public function test_a_number_that_cannot_be_reached_is_left_alone_until_it_changes(): void
    {
        $contact = $this->agree($this->fellow);
        $this->refuse = ['code' => 131026, 'message' => 'Message undeliverable'];
        $this->review($this->work());
        $this->send();
        $this->assertSame('failed', WhatsAppMessage::first()->status);
        $this->assertStringContainsString('cannot reach this number', WhatsAppMessage::first()->error);
        $this->assertSame('unreachable', $contact->fresh()->problem);
        $this->refuse = null;
        $this->review($this->work('Second page'));
        $this->send();
        $this->assertCount(1, $this->gone(), 'no second try');
        $this->actingAs($this->fellow)->patch(route('profile.update'), ['phone' => '699 00 00 00'])->assertRedirect();
        $this->assertNull($contact->fresh()->problem);
        $this->review($this->work('Third page'));
        $this->send();
        $this->assertSame('+237699000000', $this->gone()[1]['to']);
    }

    public function test_a_problem_with_the_account_makes_everything_wait_and_tells_the_team_once(): void
    {
        $this->agree($this->fellow);
        $this->refuse = ['code' => 190, 'message' => 'Invalid OAuth access token'];
        $this->review($this->work());
        $this->send();
        $this->send(5);
        $this->send(40);
        $this->assertSame('waiting', WhatsAppMessage::first()->status);
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'WhatsApp messages are waiting')->count());
        $this->refuse = null;
        $this->send(35);
        $this->assertSame('sent', WhatsAppMessage::first()->status);
        $this->assertNull(WhatsAppState::read('paused'));
    }

    public function test_a_text_that_costs_more_is_only_sent_when_the_team_allows_it(): void
    {
        $this->agree($this->fellow);
        $texts = WhatsAppState::read('texts');
        $texts['iks_work_back_1']['category'] = 'MARKETING';
        WhatsAppState::write('texts', $texts);
        $this->review($this->work());
        $this->send();
        $this->assertSame([], $this->gone());
        WhatsAppState::write('pay_more', true);
        $this->send(35);
        $this->assertCount(1, $this->gone());
    }

    public function test_the_delivery_reports_only_go_forward(): void
    {
        $this->agree($this->fellow);
        $this->review($this->work());
        $this->send();
        $this->report('wamid.1', 'read')->assertOk();
        $this->report('wamid.1', 'delivered')->assertOk();
        $m = WhatsAppMessage::first();
        $this->assertSame('read', $m->status);
        $this->assertNotNull($m->delivered_at);
        // A report that is faster than our own note.
        $this->review($this->work('Second page'));
        $this->travel(11)->minutes();
        $this->report('wamid.2', 'delivered')->assertOk();
        app(Outbox::class)->run();
        $this->assertSame('delivered', WhatsAppMessage::where('wamid', 'wamid.2')->first()->status);
        // And one that says it failed after all.
        $this->review($this->work('Third page'));
        $this->send();
        $this->report('wamid.3', 'failed', ['errors' => [['code' => 131026, 'title' => 'Message undeliverable']]])->assertOk();
        $this->assertSame('failed', WhatsAppMessage::where('wamid', 'wamid.3')->first()->status);
    }

    // ---- what people write -----------------------------------------------------------------------------------------

    public function test_only_packets_signed_by_meta_are_read(): void
    {
        $this->meta(['metadata' => ['phone_number_id' => '111222333'], 'messages' => [['from' => '237677123456', 'id' => 'x', 'type' => 'text', 'text' => ['body' => 'STOP']]]], 'messages', 'wrong')->assertForbidden();
        $this->postJson('/webhooks/whatsapp', ['entry' => []])->assertForbidden();
        config(['whatsapp.app_secret' => null]);
        $this->meta([], 'messages', '')->assertForbidden();
        $this->assertSame(0, WhatsAppMessage::count());
    }

    public function test_meta_can_check_our_address(): void
    {
        $word = app(Setup::class)->verifyWord();
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=77')->assertForbidden();
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=77')->assertForbidden();
        $this->assertNull(WhatsAppState::read('verified_at'));
        $this->get("/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token={$word}&hub.challenge=77")->assertOk()->assertSee('77', false);
        $this->assertNotNull(WhatsAppState::read('verified_at'));
    }

    public function test_stop_ends_the_messages_and_start_brings_them_back(): void
    {
        $contact = $this->agree($this->fellow, true);
        $this->review($this->work());
        $this->writes('237677123456', 'Stop.')->assertOk();
        $this->assertFalse($contact->fresh()->agrees());
        $this->assertFalse($contact->fresh()->evening);
        $this->send();
        $sent = $this->gone();
        $this->assertCount(1, $sent, 'only the confirmation');
        $this->assertStringContainsString('You get no more notices here', $sent[0]['text']['body']);
        $this->assertSame(0, Notification::where('user_id', $this->admin->id)->count(), 'the team is not disturbed');
        $this->review($this->work('Second page'));
        $this->send();
        $this->assertCount(1, $this->gone());

        $this->writes('237677123456', 'START', 'wamid.in2')->assertOk();
        $this->assertTrue($contact->fresh()->agrees());
        // Somebody who writes "stop" inside a sentence wants an answer.
        $this->writes('237677123456', 'The programme does not stop when I press the button, why?', 'wamid.in3')->assertOk();
        $this->assertTrue($contact->fresh()->agrees());
    }

    public function test_a_message_reaches_the_team_and_the_answer_goes_back(): void
    {
        $this->agree($this->admin);
        $this->writes('237677123456', 'Good morning, I cannot come on Friday.')->assertOk();
        $this->writes('237677123456', 'Good morning, I cannot come on Friday.')->assertOk(); // Meta sends some things twice
        $this->writes('237677123456', 'Can we take Monday?', 'wamid.in2')->assertOk();
        $contact = WhatsAppContact::where('user_id', $this->fellow->id)->sole();
        $this->assertSame(2, $contact->messages()->where('direction', 'in')->count());
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', '💬 Ada wrote on WhatsApp')->count(), 'one notice for one conversation');

        $this->send(0);
        $this->assertStringContainsString('has reached the I-NNOVA team', $this->gone()[0]['text']['body']);

        $page = $this->actingAs($this->admin)->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('WhatsApp (1 open)')->assertSee('Can we take Monday?')->assertSee('Send on WhatsApp');
        $rows = collect($this->getJson(route('admin.bubble.index'))->json('groups'))->flatMap(fn ($g) => $g['rows'])->keyBy('key');
        $this->assertStringContainsString('Can we take Monday?', $rows["chat:{$contact->id}:{$contact->messages()->max('id')}"]['text']);

        $this->postJson(route('admin.bubble.chat', $contact), ['text' => 'Yes, Monday at 10.'])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('Yes, Monday at 10.', last($this->gone())['text']['body']);
        $this->assertSame(0, WhatsAppContact::waiting()->count());
        $this->postJson(route('admin.bubble.chat', $contact), ['text' => 'Yes, Monday at 10.'])->assertStatus(409);
        $this->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('Yes, Monday at 10.')->assertSee('Answered');

        $this->send(); // the team member on the phone hears nothing: it is answered
        $this->assertSame('seen', WhatsAppMessage::where('user_id', $this->admin->id)->where('kind', 'admin_help')->first()->reason);

        $this->travel(25)->hours();
        $this->post(route('admin.whatsapp.answer', $contact), ['text' => 'And the room is upstairs.'])->assertSessionHas('error');
        $this->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('The 24 hours are over.');
    }

    public function test_strangers_can_write_and_photos_are_not_loaded(): void
    {
        $this->writes('33612345678', 'Hello, how can I join?')->assertOk();
        $contact = WhatsAppContact::whereNull('user_id')->sole();
        $this->assertSame('Ada L (not in the portal)', $contact->label());
        $this->writes('33612345678', '', 'wamid.p1', ['type' => 'image', 'image' => ['id' => '9', 'caption' => 'My paper']])->assertOk();
        $this->assertSame('[a photo] My paper', $contact->messages()->where('direction', 'in')->latest('id')->first()->body);
        // Later they get an account with this number: the history comes along.
        $new = $this->person('Marie Curie', '+33 6 12 34 56 78');
        $this->assertSame($contact->id, $this->agree($new)->id);
    }

    public function test_free_words_are_used_while_a_conversation_is_open(): void
    {
        $this->agree($this->fellow);
        $this->writes('237677123456', 'Hello')->assertOk();
        app(HelpService::class)->answer($this->help($this->fellow), $this->admin, 'Sort the numbers first.');
        $this->send();
        $this->send(1);
        $last = last($this->gone());
        $this->assertSame('text', $last['type']);
        $this->assertStringContainsString("has answered your question:\n\nSort the numbers first.", $last['text']['body']);
        $this->assertStringContainsString('https://innovakickstarter.com/w/', $last['text']['body']);
    }

    // ---- the button in a message -----------------------------------------------------------------------------------

    public function test_the_button_leads_to_the_page_and_needs_a_sign_in(): void
    {
        $this->agree($this->fellow);
        $work = $this->work();
        $this->review($work);
        $m = WhatsAppMessage::first();
        $page = route('curriculum.activity.show', $work->curriculum_activity_id);
        $this->get("/w/{$m->code}")->assertRedirect($page);
        $this->assertNull($m->fresh()->opened_at, 'a visitor has not read it');
        $this->get($page)->assertRedirect(route('login'));
        $this->actingAs($this->fellow)->get("/w/{$m->code}")->assertRedirect($page);
        $this->assertNotNull($m->fresh()->opened_at);
        $this->assertTrue($m->notification->fresh()->is_read);
        $this->get('/w/doesnotexist')->assertRedirect(url('/dashboard'));
        $m->update(['url' => '//evil.example/x']);
        $this->assertStringStartsWith(url('/'), $this->get("/w/{$m->code}")->headers->get('Location'));
    }

    // ---- saying yes and no -----------------------------------------------------------------------------------------

    public function test_the_window_asks_once_and_takes_both_answers(): void
    {
        foreach (['welcome', 'guide:dashboard', 'today'] as $k) {
            FellowPrompt::create(['fellow_id' => $this->fellow->id, 'key' => $k, 'seen_at' => now()]);
        }
        $this->actingAs($this->fellow)->get(route('dashboard'))->assertOk()->assertSee('Do you want your news on WhatsApp?')->assertSee('677 12 34 56');
        $this->get(route('dashboard'))->assertSee('Do you want your news on WhatsApp?'); // it waits for an answer
        $this->from(route('dashboard'))->post(route('portal.whatsapp'), ['answer' => 'yes', 'phone' => '12'])->assertRedirect(route('dashboard'))->assertSessionHasErrorsIn('whatsapp', 'phone');
        $this->assertSame(0, WhatsAppContact::count());
        $this->from(route('dashboard'))->post(route('portal.whatsapp'), ['answer' => 'yes', 'phone' => '699 11 22 33', 'evening' => '1'])->assertRedirect(route('dashboard'));
        $c = WhatsAppContact::where('user_id', $this->fellow->id)->sole();
        $this->assertTrue($c->agrees() && $c->evening);
        $this->assertSame('237699112233', $c->number);
        $this->assertSame('699 11 22 33', $this->fellow->fresh()->phone);
        $this->get(route('dashboard'))->assertDontSee('Do you want your news on WhatsApp?');

        $other = $this->person('Grace Hopper', '677 55 44 33');
        $this->actingAs($other)->post(route('portal.whatsapp'), ['answer' => 'no', 'phone' => ''])->assertRedirect();
        $this->assertFalse(WhatsAppContact::where('user_id', $other->id)->exists());
        $this->assertTrue(FellowPrompt::where('fellow_id', $other->id)->where('key', 'whatsapp')->exists());
    }

    public function test_the_profile_changes_the_choice(): void
    {
        $this->actingAs($this->fellow)->get(route('profile.edit'))->assertOk()->assertSee('News on WhatsApp');
        $this->patch(route('profile.update'), ['phone' => '', 'whatsapp' => '1'])->assertSessionHasErrors('phone');
        $this->patch(route('profile.update'), ['phone' => '677 12 34 56', 'whatsapp' => '1', 'whatsapp_evening' => '1'])->assertRedirect(route('profile.show'));
        $c = WhatsAppContact::where('user_id', $this->fellow->id)->sole();
        $this->assertTrue($c->agrees() && $c->evening);
        $this->patch(route('profile.update'), ['phone' => '677 12 34 56', 'whatsapp' => '0', 'whatsapp_evening' => '0'])->assertRedirect();
        $this->assertFalse($c->fresh()->agrees());
        $this->patch(route('profile.update'), ['phone' => '+237 677 12 34 56 / 699'])->assertSessionHasErrors('phone');
        // An admin inside the account cannot say yes for the fellow.
        $this->withSession(['impersonate_original_id' => $this->admin->id])->patch(route('profile.update'), ['phone' => '677 12 34 56', 'whatsapp' => '1']);
        $this->assertFalse($c->fresh()->agrees());
    }

    public function test_the_evening_reminder_only_comes_when_it_was_asked_for(): void
    {
        $this->agree($this->fellow);
        $other = $this->person('Grace Hopper', '677 55 44 33');
        $this->agree($other, true);
        $this->travelTo(Carbon::parse('2026-12-16 18:00:00'));
        $this->artisan('today:remind')->assertSuccessful();
        $this->artisan('today:remind')->assertSuccessful();
        $waiting = WhatsAppMessage::where('kind', 'evening')->get();
        $this->assertSame([$other->id], $waiting->pluck('user_id')->all());
        $this->send(1);
        $sent = $this->gone();
        $this->assertSame('iks_evening_1', $sent[0]['template']['name']);
        $this->assertMatchesRegularExpression('/^\d+ things?$/', $sent[0]['template']['components'][0]['parameters'][1]['text']);
    }

    // ---- the other events ------------------------------------------------------------------------------------------

    public function test_interviews_and_fees_ring_the_bell_and_reach_whatsapp(): void
    {
        $this->agree($this->fellow);
        $mentor = User::factory()->create(['role' => 'mentor', 'name' => 'Mona Mentor', 'is_active' => true]);
        $mentor->assignRole('mentor');
        $i = InterviewSession::create(['fellow_id' => $this->fellow->id, 'interviewer_id' => $mentor->id, 'title' => 'Junior analyst interview', 'mode' => 'human', 'status' => 'scheduled', 'scheduled_at' => '2026-12-17 14:00:00', 'type' => 'behavioral', 'track_id' => $this->track->id]);
        $this->artisan('notices:ahead', ['what' => 'interviews'])->assertSuccessful();
        $this->artisan('notices:ahead', ['what' => 'interviews'])->assertSuccessful();
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_INTERVIEW_REMINDER)->count());
        $this->send(1);
        $this->assertSame(['Ada', 'Junior analyst interview', 'Thursday 17 December', '14:00'], array_column($this->gone()[0]['template']['components'][0]['parameters'], 'text'));

        $this->actingAs($this->admin)->post(route('admin.interviews.cancel', $i), ['reason' => 'The interviewer is ill.'])->assertRedirect();
        $this->assertStringContainsString('The interviewer is ill.', Notification::where('user_id', $this->fellow->id)->where('title', 'Your interview was cancelled')->sole()->message);
        $this->assertSame(1, Notification::where('user_id', $mentor->id)->count());
        $this->send();
        $this->assertSame('iks_interview_cancelled_1', $this->gone()[1]['template']['name']);

        Fee::create(['fellow_id' => $this->fellow->id, 'reference' => 'FEE-1', 'title' => 'Internship fee', 'amount_total' => 20000, 'amount_paid' => 0, 'currency' => 'XAF', 'plan_type' => 'full', 'status' => Fee::STATUS_ACTIVE, 'first_due_date' => '2026-12-19', 'final_due_date' => '2026-12-19', 'assigned_by' => $this->admin->id, 'assigned_at' => now()]);
        $this->artisan('notices:ahead', ['what' => 'fees'])->assertSuccessful();
        $this->artisan('notices:ahead', ['what' => 'fees'])->assertSuccessful();
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_FEE_DUE)->count());
        $this->send();
        $this->assertSame(['Ada', '20 000', 'Internship fee', 'Saturday 19 December'], array_column($this->gone()[2]['template']['components'][0]['parameters'], 'text'));
    }

    // ---- the page of the team --------------------------------------------------------------------------------------

    public function test_the_page_leads_through_the_setup(): void
    {
        WhatsAppState::query()->delete();
        config(['whatsapp.mode' => 'off', 'whatsapp.phone_number_id' => null, 'whatsapp.account_id' => null, 'whatsapp.token' => null, 'whatsapp.app_secret' => null]);
        $this->app->forgetInstance(\App\Services\Integrations\IntegrationSettings::class);
        $this->app->singleton(\App\Services\Integrations\IntegrationSettings::class);
        $page = fn (string $tab = 'setup') => $this->actingAs($this->admin)->get(route('admin.whatsapp.index', ['tab' => $tab]))->assertOk();
        $page()->assertSee('Connect (0 of 11)')->assertSee('Make the app at Meta')->assertSee(route('whatsapp.webhook'))->assertSee(route('privacy') . '#delete');
        $page('texts')->assertSee('Read the review')->assertSee('Not at Meta yet')->assertDontSee('Send it to me');
        $page('log')->assertSee('Nothing was sent yet.');
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'on'])->assertSessionHas('error', 'Not yet: step 1 is still open.');

        foreach (['app', 'number'] as $s) {
            $this->post(route('admin.whatsapp.tick'), ['step' => $s, 'done' => 1])->assertRedirect();
        }
        $page()->assertSee('Connect (2 of 11)');
        $this->post(route('admin.whatsapp.keys'), ['values' => ['whatsapp_phone_number_id' => '12 34', 'whatsapp_account_id' => '444555666']])->assertSessionHasErrors('values.whatsapp_phone_number_id');
        $this->post(route('admin.whatsapp.keys'), ['values' => ['whatsapp_phone_number_id' => '444555666', 'whatsapp_account_id' => '444555666']])->assertSessionHas('error');
        $this->post(route('admin.whatsapp.keys'), ['values' => ['whatsapp_phone_number_id' => ' 111222333 ', 'whatsapp_account_id' => '444555666']])->assertSessionHas('success', 'Saved.');
        $this->assertSame('111222333', config('whatsapp.phone_number_id'));

        Http::fake([
            'graph.facebook.com/*/111222333?*' => Http::response(['display_phone_number' => '+237 6 70 00 00 00', 'verified_name' => 'I-NNOVA Kickstarter', 'status' => 'PENDING', 'platform_type' => 'NOT_APPLICABLE']),
            'graph.facebook.com/*/444555666/message_templates*' => fn ($r) => $r->method() === 'GET' ? Http::response(['data' => []]) : Http::response(['id' => '1', 'status' => 'PENDING', 'category' => 'UTILITY']),
            'graph.facebook.com/*/register' => Http::response(['success' => true]),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
        ]);
        $token = 'EAA' . str_repeat('k', 60);
        $this->post(route('admin.whatsapp.keys'), ['values' => ['whatsapp_token' => $token]])->assertSessionHas('success', 'Saved, and it works: Meta knows our number.');
        $this->assertSame('111222333', config('whatsapp.phone_number_id'), 'the other values stay');
        $html = $page()->assertSee('Connect (4 of 11)')->assertSee('+237 6 70 00 00 00')->getContent();
        $this->assertStringNotContainsString($token, $html, 'the key is never shown again');

        $this->post(route('admin.whatsapp.register'), ['pin' => '12'])->assertSessionHasErrors('pin');
        $this->post(route('admin.whatsapp.register'), ['pin' => '123456'])->assertSessionHas('success');
        $this->post(route('admin.whatsapp.tick'), ['step' => 'card', 'done' => 1]);
        $this->post(route('admin.whatsapp.keys'), ['values' => ['whatsapp_app_secret' => str_repeat('ab12', 8)]])->assertSessionHas('success', 'Saved.');
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=' . WhatsAppState::read('verify_word') . '&hub.challenge=1')->assertOk();
        $this->post(route('admin.whatsapp.connect'))->assertSessionHas('success');
        $this->post(route('admin.whatsapp.tick'), ['step' => 'published', 'done' => 1]);
        $page()->assertSee('Connect (8 of 11)');
        $this->post(route('admin.whatsapp.texts'))->assertSessionHas('success');
        $this->assertCount(count(Texts::ALL), WhatsAppState::read('texts'));
        foreach (Texts::ALL as $t) {
            $this->meta(['event' => 'APPROVED', 'message_template_name' => $t[1], 'message_template_category' => 'UTILITY'], 'message_template_status_update')->assertOk();
        }
        $page()->assertSee('Connect (9 of 11)');
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'on'])->assertSessionHas('error', 'Not yet: step 10 is still open.');
        $this->post(route('admin.whatsapp.phone'), ['phone' => '677 00 00 01', 'agree' => 1])->assertSessionHas('success');
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'test'])->assertSessionHas('success');
        $this->post(route('admin.whatsapp.example'), ['kind' => 'work_approved'])->assertSessionHas('success', 'Sent. Look at your phone.');
        $this->report(WhatsAppMessage::whereNotNull('sent_by')->first()->wamid, 'delivered');
        $this->writes('237677000001', 'Hello');
        $page()->assertSee('Connect (10 of 11)');
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'on'])->assertSessionHas('success');
        $this->assertTrue(Notices::offered());
        $page()->assertSee('Everything is connected.');
        $page('log')->assertSee('Example')->assertSee('Arrived');
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'off'])->assertSessionHas('success', 'WhatsApp is off. Nothing is sent.');
        $this->assertFalse(Notices::offered());
    }

    public function test_only_the_team_can_open_the_page(): void
    {
        $this->actingAs($this->fellow)->get(route('admin.whatsapp.index'))->assertForbidden();
        $this->post(route('admin.whatsapp.mode'), ['mode' => 'off'])->assertForbidden();
        $c = $this->agree($this->fellow);
        $this->post(route('admin.whatsapp.answer', $c), ['text' => 'Hello there'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.integrations.index'))->assertOk()->assertSee(route('admin.whatsapp.index'))->assertDontSee('values[whatsapp_token]', false);
        $this->assertSame('on', config('whatsapp.mode'));
    }

    public function test_a_refused_or_changed_text_is_noticed(): void
    {
        $this->meta(['event' => 'REJECTED', 'message_template_name' => 'iks_fee_due_1', 'reason' => 'TAG_CONTENT_MISMATCH'], 'message_template_status_update')->assertOk();
        $this->assertFalse(Outbox::approved('iks_fee_due_1'));
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'Meta does not allow one of our WhatsApp texts')->count());
        $this->meta(['message_template_name' => 'iks_answer_1', 'new_category' => 'MARKETING', 'correct_category' => 'MARKETING'], 'template_category_update')->assertOk();
        $this->assertTrue(Outbox::approved('iks_answer_1'), 'only announced');
        $this->meta(['message_template_name' => 'iks_answer_1', 'previous_category' => 'UTILITY', 'new_category' => 'MARKETING'], 'template_category_update')->assertOk();
        $this->assertFalse(Outbox::approved('iks_answer_1'));
        $this->actingAs($this->admin)->get(route('admin.whatsapp.index', ['tab' => 'texts']))->assertSee('Approved as advertising')->assertSee('counts as advertising');
    }

    public function test_old_messages_are_forgotten_as_the_privacy_page_says(): void
    {
        $this->writes('33612345678', 'Hello, how can I join?')->assertOk();
        $this->travel(13)->months();
        $this->writes('237677123456', 'Hello', 'wamid.new')->assertOk();
        $this->assertSame(1, Setup::forgetOld() > 0 ? 1 : 0);
        $this->assertSame(['237677123456'], WhatsAppContact::pluck('number')->all());
        $this->assertSame(0, WhatsAppMessage::where('created_at', '<', now()->subMonths(12))->count());
    }

    // ---- privacy ---------------------------------------------------------------------------------------------------

    public function test_the_privacy_page_is_open_to_everybody_and_linked(): void
    {
        $page = $this->get('/privacy')->assertOk()->assertSee('id="delete"', false)->assertSee('STOP')->assertSee('12 months')->assertDontSee('noindex');
        foreach (['/', '/login', '/register'] as $url) {
            $this->get($url)->assertOk()->assertSee(route('privacy'));
        }
        $this->assertStringNotContainsString('@endif', $page->getContent());
    }

    public function test_a_closed_page_is_closed_for_everybody_outside(): void
    {
        $this->fellow->update(['is_public' => false]);
        $this->get(route('public.profile.show', $this->fellow))->assertNotFound();
        $this->fellow->update(['is_public' => true, 'profile_completed_at' => null]);
        $this->get(route('public.profile.show', $this->fellow))->assertNotFound(); // the application is not finished
        $this->fellow->update(['profile_completed_at' => now()]);
        $this->get(route('public.profile.show', $this->fellow))->assertOk();
    }
}
