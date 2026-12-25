<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\CurriculumSubmissionUpdate;
use App\Models\Fee;
use App\Models\FellowPrompt;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\Presentation;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\Bubble\AdminBubble;
use App\Services\Bubble\FellowBubble;
use App\Services\CurriculumService;
use App\Services\FeeService;
use App\Services\HelpService;
use App\Services\PresentationService;
use App\Services\RecruiterService;
use App\Services\WhatsApp\Notices;
use App\Services\WhatsApp\Outbox;
use App\Services\WhatsApp\Setup;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\WhatsAppCase;

/** The cases that a first look does not see: late reports, changed numbers, two people writing at once, trouble at Meta, and old data. */
class WhatsAppCornersTest extends WhatsAppCase
{
    protected const PHONE = '237677123456';

    protected function chat(): WhatsAppContact
    {
        return WhatsAppContact::where('user_id', $this->fellow->id)->sole();
    }

    protected function mentor(): User
    {
        $m = User::factory()->create(['role' => 'mentor', 'name' => 'Mona Mentor', 'is_active' => true]);
        $m->assignRole('mentor');

        return $m;
    }

    /** What the messages said, oldest first: the name of the text, or the free words. */
    protected function said(): array
    {
        return array_map(fn ($m) => $m['template']['name'] ?? $m['text']['body'], $this->gone());
    }

    // ---- who it is about -------------------------------------------------------------------------------------------

    public function test_a_late_report_says_nothing_about_a_new_number(): void
    {
        $this->agree($this->fellow);
        $this->review($this->work());
        $this->send();
        $sent = WhatsAppMessage::sole();
        $this->fellow->update(['phone' => '699 11 22 33']);
        WhatsAppContact::of($this->fellow->fresh());

        $this->report($sent->wamid, 'failed', ['recipient_user_id' => 'CM.OLD', 'errors' => [['code' => 131026, 'title' => 'Undeliverable']]])->assertOk();
        $this->assertSame('failed', $sent->fresh()->status);
        $this->assertNull($this->chat()->problem, 'the new number is not marked');
        $this->assertNull($this->chat()->wa_user_id, 'and not tied to the owner of the old one');
    }

    public function test_an_answer_goes_to_the_phone_that_asked(): void
    {
        $this->agree($this->fellow);
        $this->chat()->update(['wa_user_id' => 'CM.ADA']);
        // Ada writes from her second phone; Meta says that it is the same person.
        $this->writes('', 'I have a question about my fee.', 'wamid.in1', ['from' => '237699112233', 'from_user_id' => 'CM.ADA', 'type' => 'text', 'text' => ['body' => 'I have a question about my fee.']])->assertOk();
        $this->assertSame('237699112233', $this->chat()->wrote_from);
        $this->assertSame(self::PHONE, $this->chat()->number, 'the number in the portal stays theirs to change');
        app(Outbox::class)->answer($this->chat(), $this->admin, 'Which fee do you mean?');
        $this->assertSame('+237699112233', last($this->gone())['to']);

        $this->review($this->work());
        $this->send();
        $this->assertSame('+' . self::PHONE, last($this->gone())['to'], 'notices go to the number they agreed with');
        $this->assertSame('iks_work_back_1', last($this->gone())['template']['name'], 'and free words are not open there');
    }

    public function test_words_that_ask_for_silence_are_understood(): void
    {
        $n = 0;
        foreach (['Please stop sending me these messages' => true, '*STOP*' => true, '“STOP”' => true, 'STOP STOP STOP' => true, 'Stop please' => true, "Please don't send me messages" => true, 'Arrêtez svp' => true, 'No more messages please' => true,
            'Stop disturbing me' => true, 'STOP ok' => true, 'Arrêtez ça' => true, "I don't want any more messages" => true, "Please don't stop" => false, "I don't want to stop" => false, 'It stopped' => false, 'You never send me messages' => false,
            "I don't want to receive these messages" => true, 'I want to stop receiving these messages' => true, "Ne m'envoyez plus de messages" => true, 'Je ne veux plus recevoir vos messages' => true, 'Merci de ne plus m\'envoyer de messages' => true,
            "Thank you, don't send me more messages" => true, 'Arrêtez de déranger' => true, 'Stop at once' => true,
            'Hello, you never send me messages' => false, "Hello sir, you don't send me messages anymore" => false, "Hello, I don't receive messages anymore" => false, "Vous ne m'envoyez plus de messages" => false, 'Je ne reçois plus de messages' => false,
            "I don't want to write it here" => false, 'Stop at chapter 3' => false, 'Arrêt maladie' => false, 'Je ne veux plus de ce stage' => false,
            'The programme does not stop when I press the button, why?' => false, 'My internet stopped, can I send my work tomorrow?' => false, 'I want to stop my internship' => false, 'When does the bus stop?' => false] as $words => $stops) {
            app(Notices::class)->agree($this->fellow->fresh(), 'window');
            $this->writes(self::PHONE, $words, 'wamid.s' . ++$n)->assertOk();
            $this->assertSame(!$stops, $this->chat()->agrees(), $words);
        }
        // More than the bare word: a person reads it as well.
        $this->assertSame('received', WhatsAppMessage::where('body', 'Please stop sending me these messages')->sole()->status);
        $this->assertSame('handled', WhatsAppMessage::where('body', 'STOP STOP STOP')->sole()->status);
    }

    public function test_the_team_can_stop_the_notices_when_somebody_asks_for_it(): void
    {
        $contact = $this->agree($this->fellow);
        $this->review($this->work());
        $this->writes(self::PHONE, 'My mother uses this phone now, I want nothing here any more.');
        $this->actingAs($this->admin)->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('They want no more notices');
        $this->get(route('admin.fellows.show', $this->fellow))->assertOk()->assertSee('Gets our notices on WhatsApp.');
        $this->post(route('admin.whatsapp.stop', $contact))->assertRedirect(route('admin.support.index', ['tab' => 'whatsapp']) . '#chat-' . $contact->id)->assertSessionHas('success');
        $this->assertFalse($contact->fresh()->agrees());
        $this->assertSame('stopped', WhatsAppMessage::where('kind', 'work_back')->sole()->reason);
        $this->assertSame(1, WhatsAppContact::waiting()->count(), 'what they wrote still waits for an answer');
        $this->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertDontSee('They want no more notices');
        $this->get(route('admin.fellows.show', $this->fellow))->assertDontSee('Gets our notices on WhatsApp.');
        $this->actingAs($this->fellow)->post(route('admin.whatsapp.stop', $contact))->assertForbidden();
    }

    // ---- talking ---------------------------------------------------------------------------------------------------

    public function test_the_team_sees_which_number_wrote(): void
    {
        $contact = $this->agree($this->fellow);
        $this->writes('237677123456', 'Good morning');
        $page = fn () => $this->actingAs($this->admin)->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk();
        $page()->assertSee('+237677123456');
        $contact->fresh()->update(['wrote_from' => '237699000000']);
        $page()->assertSee('wrote from +237699000000');
        $contact->fresh()->update(['wrote_from' => 'CM.1234567890']); // somebody who hides the number
        $page()->assertSee('WhatsApp does not show the number')->assertDontSee('CM.1234567890');
    }

    /** "word@if" is not a directive for Blade: it stands on the page as it is. */
    public function test_no_page_has_a_directive_glued_to_a_word(): void
    {
        $bad = [];
        foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views')) as $file) {
            if (preg_match('/[A-Za-z0-9_]@(if|elseif|else|endif|foreach|endforeach|forelse|endforelse|php|endphp|include|error|enderror|checked|selected|disabled|csrf|isset|endisset|unless|endunless)\b/', $file->getContents(), $m)) {
                $bad[] = $file->getRelativePathname() . ': ' . $m[0];
            }
        }
        $this->assertSame([], $bad);
    }

    public function test_an_answer_only_counts_for_what_was_on_the_screen(): void
    {
        $this->writes(self::PHONE, 'Hello, are you there?', 'wamid.a1');
        $contact = $this->chat();
        $row = collect(app(AdminBubble::class)->build($this->admin)['groups'])->flatMap(fn ($g) => $g['rows'])->first(fn ($r) => str_starts_with($r['key'], 'chat:'));
        // While somebody types the answer, Ada writes again.
        $this->travel(2)->minutes();
        $this->writes(self::PHONE, 'My interview is in one hour and the link does not work!', 'wamid.a2');
        $this->actingAs($this->admin)->postJson($row['data']['send'], ['text' => 'Yes, hello. How can I help?'])->assertOk()->assertJsonFragment(['said' => 'Sent on WhatsApp. They wrote again in the meantime.']);
        $this->assertSame(1, WhatsAppContact::waiting()->count());
        $next = collect(app(AdminBubble::class)->build($this->admin)['groups'])->flatMap(fn ($g) => $g['rows'])->first(fn ($r) => str_starts_with($r['key'], 'chat:'));
        $this->assertNotSame($row['key'], $next['key'], 'a new message is announced again');
        $this->assertStringContainsString('the link does not work', $next['text']);
        $this->postJson($row['data']['send'], ['text' => 'Yes, hello. How can I help?'])->assertStatus(409);

        // The same on the Support page, with "No answer needed".
        $first = $contact->messages()->where('direction', 'in')->max('id');
        $this->writes(self::PHONE, 'Hello???', 'wamid.a3');
        $this->post(route('admin.whatsapp.done', $contact), ['upto' => $first])->assertSessionHas('success', 'Put away. But they wrote again in the meantime: read it below.');
        $this->assertSame(1, WhatsAppContact::waiting()->count());
        $this->post(route('admin.whatsapp.done', $contact), ['upto' => $contact->messages()->max('id')])->assertSessionHas('success', 'Put away.');
        $this->assertSame(0, WhatsAppContact::waiting()->count());
    }

    public function test_an_answer_that_was_not_sent_is_kept(): void
    {
        $this->writes(self::PHONE, 'Can somebody help me?');
        $contact = $this->chat();
        $this->refuse = ['code' => 131016, 'message' => 'Service unavailable'];
        $to = $this->actingAs($this->admin)->post(route('admin.whatsapp.answer', $contact), ['text' => 'Look at chapter 2, the second picture.', 'upto' => $contact->messages()->max('id')]);
        $to->assertRedirect(route('admin.support.index', ['tab' => 'whatsapp']) . '#chat-' . $contact->id);
        $this->assertSame('Not sent. Meta had a problem of its own. Please try it again in a few minutes.', session('error'));
        $this->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('>Look at chapter 2, the second picture.</textarea>', false);
        $this->assertSame(1, WhatsAppContact::waiting()->count());

        $this->refuse = null;
        $this->travel(25)->hours(); // too late now: the words are still there to copy
        $this->post(route('admin.whatsapp.answer', $contact), ['text' => 'Look at chapter 2, the second picture.']);
        $this->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee('Your answer was not sent. Copy it from here:')->assertSee('Look at chapter 2, the second picture.');
    }

    public function test_an_answer_that_fails_later_opens_the_question_again(): void
    {
        $this->writes(self::PHONE, 'I am stuck, can somebody help me?');
        app(Outbox::class)->answer($this->chat(), $this->admin, 'Yes, look at chapter 2.');
        $this->assertSame(0, WhatsAppContact::waiting()->count());
        $this->report(WhatsAppMessage::where('kind', 'reply')->sole()->wamid, 'failed', ['errors' => [['code' => 131000, 'title' => 'Something went wrong']]]);
        $this->assertSame(1, WhatsAppContact::waiting()->count());
        $this->assertStringContainsString('Ada Lovelace', Notification::where('user_id', $this->admin->id)->where('title', 'Your answer on WhatsApp did not arrive')->sole()->message);
    }

    public function test_six_photos_get_one_answer(): void
    {
        foreach (range(1, 6) as $i) {
            $this->writes(self::PHONE, '', "wamid.p{$i}", ['type' => 'image', 'image' => ['id' => "9{$i}"]])->assertOk();
        }
        $this->assertSame(1, WhatsAppMessage::where('kind', 'thanks')->count());
        $this->assertSame(6, WhatsAppMessage::where('direction', 'in')->where('body', '[a photo]')->count());
    }

    public function test_two_people_in_one_packet_are_kept_apart(): void
    {
        $ben = $this->person('Ben Two', '677 22 22 22');
        $this->agree($this->fellow)->update(['wa_user_id' => 'CM.ADA']);
        $this->agree($ben)->update(['wa_user_id' => 'CM.BEN']);
        $this->meta(['contacts' => [['wa_id' => self::PHONE, 'user_id' => 'CM.ADA'], ['user_id' => 'CM.BEN']], 'messages' => [
            ['from' => self::PHONE, 'from_user_id' => 'CM.ADA', 'id' => 'wamid.1', 'type' => 'text', 'text' => ['body' => 'Hello']],
            ['from' => self::PHONE, 'from_user_id' => 'CM.ADA', 'id' => 'wamid.2', 'type' => 'text', 'text' => ['body' => 'Are you there?']],
            ['from_user_id' => 'CM.BEN', 'id' => 'wamid.3', 'type' => 'text', 'text' => ['body' => 'STOP']]]])->assertOk();
        $this->assertTrue($this->chat()->agrees());
        $this->assertSame(2, $this->chat()->messages()->where('direction', 'in')->count());
        $this->assertFalse(WhatsAppContact::where('user_id', $ben->id)->sole()->agrees());
    }

    public function test_start_brings_back_everybody_whom_the_same_stop_ended(): void
    {
        $ben = $this->person('Ben Two', '677 12 34 56');
        $cid = $this->person('Cid Three', '677 12 34 56');
        foreach ([$this->fellow, $ben, $cid] as $who) {
            $this->agree($who);
        }
        $yes = fn () => array_map(fn ($u) => WhatsAppContact::where('user_id', $u->id)->sole()->agrees(), [$this->fellow, $ben, $cid]);
        app(Notices::class)->stop(WhatsAppContact::where('user_id', $cid->id)->sole()); // in the profile, some time before
        $this->travel(5)->minutes();
        $this->writes(self::PHONE, 'STOP', 'wamid.x1');
        $this->assertSame([false, false, false], $yes());
        $this->travel(5)->minutes();
        $this->writes(self::PHONE, 'START', 'wamid.x2');
        $this->assertSame([true, true, false], $yes());
    }

    public function test_a_closed_old_account_does_not_take_the_place_of_the_new_one(): void
    {
        $old = $this->person('Old Account', '677 12 34 56');
        $this->agree($old);
        $old->delete();
        $this->agree($this->fellow);
        $this->writes(self::PHONE, 'Hello');
        $this->assertSame(1, $this->chat()->messages()->where('direction', 'in')->count());
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', '💬 Ada wrote on WhatsApp')->count());
    }

    public function test_a_question_can_be_answered_after_the_number_was_changed(): void
    {
        $this->agree($this->fellow);
        $this->writes(self::PHONE, 'I get a new number today. Does the old link still work?');
        $this->travel(5)->minutes();
        $this->actingAs($this->fellow)->patch(route('profile.update'), ['name' => 'Ada Lovelace', 'phone' => '699 11 22 33', 'whatsapp' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['237699112233', self::PHONE], [$this->chat()->number, $this->chat()->wrote_from]);
        $this->assertTrue(app(Outbox::class)->answer($this->chat(), $this->admin, 'Yes, it does.')->ok);
        $this->assertSame('+' . self::PHONE, last($this->gone())['to']);
        $this->review($this->work());
        $this->send();
        $this->assertSame(['+237699112233', 'iks_work_back_1'], [last($this->gone())['to'], last($this->gone())['template']['name']]);

        // They go on writing from the old phone: it is still the same person, and STOP means them.
        $this->writes(self::PHONE, 'Thank you. And what about my report?', 'wamid.in2');
        $this->assertSame(1, WhatsAppContact::whereNull('user_id')->orWhere('user_id', $this->fellow->id)->count());
        $this->assertSame(self::PHONE, $this->chat()->wrote_from);
        $this->writes(self::PHONE, 'STOP', 'wamid.in3');
        $this->assertFalse($this->chat()->agrees());
    }

    // ---- trouble at Meta -------------------------------------------------------------------------------------------

    public function test_a_message_that_meta_could_not_deliver_because_of_the_card_goes_out_later(): void
    {
        $this->agree($this->fellow);
        app(HelpService::class)->answer($this->help($this->fellow), $this->admin, 'Look at chapter 2 again.');
        $this->send();
        $m = WhatsAppMessage::sole();
        $this->report($m->wamid, 'failed', ['errors' => [['code' => 131042, 'title' => 'Business eligibility payment issue']]]);
        $this->assertSame('waiting', $m->fresh()->status);
        $this->assertTrue(app(Outbox::class)->paused());
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'WhatsApp messages are waiting')->count());
        $this->send(31);
        $this->assertSame('sent', $m->fresh()->status);
        $this->assertCount(2, $this->gone());
        $this->assertNull(WhatsAppState::read('paused'));
    }

    public function test_a_text_that_suddenly_costs_more_is_reported_to_the_team(): void
    {
        $this->meta(['message_template_name' => 'iks_work_back_1', 'message_template_language' => 'en', 'previous_category' => 'UTILITY', 'new_category' => 'MARKETING'], 'template_category_update')->assertOk();
        $this->assertStringContainsString('needs some changes', Notification::where('user_id', $this->admin->id)->where('title', 'Meta counts one of our WhatsApp texts as advertising')->sole()->message);
        $this->assertFalse(Outbox::approved('iks_work_back_1'));
    }

    public function test_reviews_go_out_one_by_one_when_the_text_for_several_is_not_allowed(): void
    {
        $this->agree($this->fellow);
        WhatsAppState::change('texts', fn ($t) => ['iks_work_several_1' => ['status' => 'PAUSED', 'category' => 'UTILITY']] + $t);
        $this->review($this->work());
        $this->review($this->work('Second lesson'));
        $this->send();
        $this->send(1);
        $this->assertSame(['iks_work_back_1', 'iks_work_back_1'], $this->said());
    }

    public function test_only_the_texts_that_are_switched_on_have_to_be_approved(): void
    {
        WhatsAppState::change('texts', fn ($t) => ['iks_evening_1' => ['status' => 'REJECTED', 'category' => 'UTILITY', 'reason' => 'INVALID_FORMAT']] + $t);
        $this->assertFalse(app(Setup::class)->steps()['texts']);
        $this->actingAs($this->admin)->get(route('admin.whatsapp.index', ['tab' => 'setup']))->assertOk()->assertSee('17 of 18 approved')->assertSee('switch its group off');
        WhatsAppState::write('notices', ['evening' => false]);
        $this->assertTrue(app(Setup::class)->steps()['texts']);
        $this->get(route('admin.whatsapp.index', ['tab' => 'setup']))->assertSee('17 of 17 approved');
    }

    public function test_a_suspension_that_is_over_no_longer_blocks(): void
    {
        $this->agree($this->fellow);
        $this->fellow->forceFill(['suspended_at' => now()->subDays(3), 'suspended_until' => now()->subDay()])->save();
        $this->review($this->work());
        $this->send();
        $this->assertCount(1, $this->gone());
    }

    public function test_old_news_is_never_the_last_word(): void
    {
        $this->agree($this->fellow);
        $i = InterviewSession::create(['fellow_id' => $this->fellow->id, 'title' => 'Junior analyst interview', 'mode' => 'human', 'status' => 'pending', 'type' => 'behavioral', 'track_id' => $this->track->id]);
        $mentor = $this->mentor()->id;
        $plan = fn (string $at) => $this->actingAs($this->admin)->post(route('admin.interviews.assign-mentor', $i), ['mentor_id' => $mentor, 'scheduled_at' => $at, 'meeting_link' => '']);
        $plan('2026-12-18T10:00');
        $this->send();
        $booked = WhatsAppMessage::sole();
        $plan('2026-12-18T15:00');
        $this->send();
        $this->report($booked->wamid, 'failed', ['errors' => [['code' => 131000, 'title' => 'Something went wrong']]]); // late
        $this->send();
        $this->send();
        $this->assertSame(['iks_interview_booked_1', 'iks_interview_moved_1'], $this->said());
        $this->assertSame('replaced', $booked->fresh()->reason);

        // Moved, and cancelled before anybody told them of the move: the day they know does not take place.
        $plan('2026-12-21T09:00');
        $this->actingAs($this->admin)->post(route('admin.interviews.cancel', $i), ['reason' => 'The interviewer is ill.']);
        $this->send();
        $this->assertSame('Friday 18 December', last($this->gone())['template']['components'][0]['parameters'][2]['text']);
    }

    public function test_a_cancelled_interview_names_the_day_they_read_in_the_portal(): void
    {
        $this->agree($this->fellow);
        $i = InterviewSession::create(['fellow_id' => $this->fellow->id, 'title' => 'Junior analyst interview', 'mode' => 'human', 'status' => 'pending', 'type' => 'behavioral', 'track_id' => $this->track->id]);
        $mentor = $this->mentor()->id;
        $plan = fn (string $at) => $this->actingAs($this->admin)->post(route('admin.interviews.assign-mentor', $i), ['mentor_id' => $mentor, 'scheduled_at' => $at, 'meeting_link' => '']);
        $plan('2026-12-18T10:00');
        Notification::where('user_id', $this->fellow->id)->update(['is_read' => true, 'read_at' => now()]);
        $this->send();
        $this->assertSame([], $this->gone());
        $plan('2026-12-21T09:00');
        $this->post(route('admin.interviews.cancel', $i), ['reason' => 'The interviewer is ill.']);
        $this->send();
        $this->assertSame(['iks_interview_cancelled_1'], $this->said());
        $this->assertSame('Friday 18 December', $this->gone()[0]['template']['components'][0]['parameters'][2]['text']);
    }

    public function test_a_fee_that_was_settled_or_moved_is_not_announced_as_due(): void
    {
        $this->agree($this->fellow);
        $fee = $this->parts();
        $this->assertSame(1, $this->reminded());
        $m = WhatsAppMessage::where('kind', 'fee_due')->sole();
        $this->send();
        $this->assertSame('sent', $m->fresh()->status, 'nothing changed: it goes out');
        app(FeeService::class)->recordPayment($fee->fresh(), ['amount' => 30000, 'method' => 'cash', 'payment_date' => '2026-12-16'], $this->admin);
        $this->report($m->fresh()->wamid, 'failed', ['errors' => [['code' => 131000, 'title' => 'Something went wrong']]]); // late
        $this->send();
        $this->send();
        $this->assertSame('replaced', $m->fresh()->reason);
        $this->assertSame(['iks_fee_due_1', 'iks_payment_received_1'], $this->said());
    }

    public function test_a_waived_fee_is_not_announced_as_due(): void
    {
        $this->agree($this->fellow);
        $fee = $this->parts();
        $this->assertSame(1, $this->reminded());
        $this->travel(2)->minutes();
        app(FeeService::class)->waiveFee($fee->fresh(), $this->admin, 'A scholarship');
        $this->send();
        $this->assertSame([], $this->gone());
    }

    public function test_several_works_in_one_message_do_not_share_the_fate_of_the_first(): void
    {
        $this->agree($this->fellow);
        $first = $this->work();
        $this->review($first);
        $this->review($this->work('Second lesson'));
        $this->refuse = ['code' => 131016, 'message' => 'Service unavailable'];
        $this->send();
        $this->refuse = null;
        app(CurriculumService::class)->undoReview($first->id);
        $this->send();
        $this->assertSame('iks_work_several_1', last($this->gone())['template']['name']);
        $this->assertSame('sent', WhatsAppMessage::where('kind', 'work_several')->sole()->status);
    }

    public function test_the_log_says_what_was_lost_and_why(): void
    {
        $this->agree($this->fellow);
        $this->review($this->work());
        $this->refuse = ['code' => 131016, 'message' => 'Service unavailable'];
        $this->send();
        $this->travel(25)->hours();
        $this->send(0);
        $m = WhatsAppMessage::sole();
        $this->assertSame(['skipped', 'too_late', 'Not sent', 'It could not go out in time. Meta had a problem of its own.'], [$m->status, $m->reason, $m->stateLabel(), $m->why()]);
        $this->actingAs($this->admin)->get(route('admin.whatsapp.index', ['tab' => 'log']))->assertOk()->assertSee('1 did not go')->assertDontSee('It is tried again');

        // Reports in the wrong order: an answer that failed does not become "sent".
        $this->refuse = null;
        $this->writes(self::PHONE, 'Hello?');
        app(Outbox::class)->answer($this->chat(), $this->admin, 'Hello Ada.');
        $a = WhatsAppMessage::where('kind', 'reply')->sole();
        foreach (['failed', 'sent', 'failed'] as $state) {
            $this->report($a->wamid, $state, $state === 'failed' ? ['errors' => [['code' => 131000, 'title' => 'x']]] : []);
        }
        $this->assertSame('failed', $a->fresh()->status);
        $this->assertSame(1, Notification::where('user_id', $this->admin->id)->where('title', 'Your answer on WhatsApp did not arrive')->count());
    }

    public function test_the_guide_does_not_stop_at_a_pause_and_keeps_what_was_typed(): void
    {
        WhatsAppState::change('texts', fn ($t) => ['iks_work_checked_1' => ['status' => 'PAUSED', 'category' => 'UTILITY']] + $t);
        $this->assertTrue(app(Setup::class)->steps()['texts']);
        $this->actingAs($this->admin)->post(route('admin.whatsapp.phone'), ['phone' => '233 44 55 66', 'at' => 'try', 'tab' => 'setup'])->assertSessionHas('error');
        $page = $this->get(route('admin.whatsapp.index', ['tab' => 'setup']))->assertOk()->assertSee('value="233 44 55 66"', false)->assertSee('{{2}}');
        $this->assertDoesNotMatchRegularExpression('/name="agree"[^>]*checked/', $page->getContent());

        // In the test nobody is alarmed about texts that were not sent to Meta yet.
        config(['whatsapp.mode' => 'test', 'whatsapp.account_id' => null]);
        WhatsAppState::write('texts', []);
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*' => \Illuminate\Support\Facades\Http::response(['id' => '1', 'display_phone_number' => '+237 6 70 00 00 00', 'status' => 'CONNECTED', 'platform_type' => 'CLOUD_API'])]);
        $this->artisan('whatsapp:check')->assertSuccessful();
        $this->assertSame(0, Notification::where('user_id', $this->admin->id)->where('title', 'like', '%not sent at the moment')->count());
    }

    // ---- what is true at the moment --------------------------------------------------------------------------------

    /** Meta says yes or no to the question about our number, and takes or refuses texts. */
    protected function number(bool &$up, ?array $refused = null): void
    {
        Http::fake([
            'graph.facebook.com/*/111222333?*' => function () use (&$up) {
                return $up ? Http::response(['display_phone_number' => '+237 6 70 00 00 00', 'status' => 'CONNECTED', 'platform_type' => 'CLOUD_API']) : Http::response(['error' => ['code' => 2, 'message' => 'Service unavailable']], 503);
            },
            'graph.facebook.com/*/444555666/message_templates*' => fn ($r) => $r->method() === 'GET' ? Http::response(['data' => []])
                : ($refused ? Http::response(['error' => $refused], 400) : Http::response(['id' => '1', 'status' => 'PENDING', 'category' => 'UTILITY'])),
        ]);
    }

    public function test_save_and_test_tests_again_and_a_short_trouble_changes_nothing(): void
    {
        $up = false;
        $this->number($up);
        $test = fn () => $this->actingAs($this->admin)->post(route('admin.whatsapp.keys'), ['tab' => 'setup', 'at' => 'token', 'values' => ['whatsapp_token' => '']]);
        $test()->assertSessionHas('error');
        $this->assertFalse(WhatsAppState::read('phone')['ok']);
        $up = true;
        $test()->assertSessionHas('success', 'Saved, and it works: Meta knows our number.');
        $this->assertTrue(WhatsAppState::read('phone')['ok']);
        $up = false; // the next morning
        $this->assertNotNull(app(Setup::class)->look());
        $this->assertTrue(WhatsAppState::read('phone')['ok']);
    }

    public function test_a_refused_text_is_named_with_the_words_of_meta(): void
    {
        $up = true;
        $this->number($up, ['code' => 100, 'message' => 'Invalid parameter', 'error_user_title' => 'Too many variables', 'error_user_msg' => 'This text has too many variables for its length.']);
        $why = app(Setup::class)->sendTexts('https://innovakickstarter.com')['why'];
        $this->assertStringContainsString('was checked and approved', $why);
        $this->assertStringContainsString('too many variables for its length', $why);
        $this->assertStringNotContainsString('wrong ID', $why);
    }

    public function test_the_guide_says_why_an_example_did_not_arrive(): void
    {
        config(['whatsapp.mode' => 'off']);
        $page = fn () => $this->actingAs($this->admin)->get(route('admin.whatsapp.index', ['tab' => 'setup']))->assertOk();
        $this->post(route('admin.whatsapp.example'), ['tab' => 'setup', 'at' => 'try', 'kind' => 'work_approved'])->assertRedirect();
        $this->actingAs($this->admin)->post(route('admin.whatsapp.example'), ['tab' => 'setup', 'at' => 'try', 'kind' => 'work_approved'])->assertSessionHas('success');
        $page()->assertSee('Is it on your phone, but not green here?');
        $this->report(WhatsAppMessage::sole()->wamid, 'failed', ['errors' => [['code' => 131042, 'title' => 'Business eligibility payment issue']]]);
        $page()->assertSee('The last example did not arrive.')->assertDontSee('Messages are waiting.');
        $this->assertNull(WhatsAppState::read('paused'), 'an example does not wait');
    }

    public function test_try_again_now_really_tries_again(): void
    {
        $up = true;
        $this->number($up);
        $this->agree($this->fellow);
        app(HelpService::class)->answer($this->help($this->fellow), $this->admin, 'Look at chapter 2 again.');
        $this->refuse = ['code' => 131042, 'message' => 'Payment'];
        $this->send();
        $this->refuse = null;
        $this->assertTrue(app(Outbox::class)->paused());
        WhatsAppState::write('texts', $texts = WhatsAppState::read('texts'));
        $this->actingAs($this->admin)->post(route('admin.whatsapp.check'), ['tab' => 'log'])->assertSessionHas('success', fn ($s) => str_contains($s, 'tried again within a minute'));
        WhatsAppState::write('texts', $texts); // the list of Meta is empty in this test
        $this->send(1);
        $this->assertSame('sent', WhatsAppMessage::where('kind', 'answer')->sole()->status);
    }

    public function test_the_bell_names_the_text_that_no_longer_fits(): void
    {
        $this->agree($this->fellow);
        $this->review($this->work());
        $this->refuse = ['code' => 132000, 'message' => 'Number of parameters does not match'];
        $this->send();
        $said = Notification::where('user_id', $this->admin->id)->where('title', 'A WhatsApp text cannot be sent')->sole()->message;
        $this->assertStringContainsString('It is this one: "Hello Ada, your work "My first web page"', $said);
    }

    public function test_the_reminder_of_tomorrow_never_comes_on_the_day_itself(): void
    {
        $this->agree($this->fellow);
        InterviewSession::create(['fellow_id' => $this->fellow->id, 'title' => 'Junior analyst interview', 'mode' => 'human', 'status' => 'scheduled', 'scheduled_at' => '2026-12-17 14:00:00', 'type' => 'behavioral', 'track_id' => $this->track->id]);
        $this->travelTo('2026-12-16 15:00:00');
        $this->artisan('notices:ahead', ['what' => 'interviews']);
        $this->refuse = ['code' => 131042, 'message' => 'Payment'];
        $this->send(1);
        $this->refuse = null;
        $this->travelTo('2026-12-17 08:00:00'); // repaired the next morning
        $this->send(0);
        $this->assertSame('too_late', WhatsAppMessage::sole()->reason);
    }

    public function test_an_interview_is_only_moved_when_its_time_changes(): void
    {
        $this->agree($this->fellow);
        $i = InterviewSession::create(['fellow_id' => $this->fellow->id, 'title' => 'Junior analyst interview', 'mode' => 'human', 'status' => 'pending', 'type' => 'behavioral', 'track_id' => $this->track->id]);
        $plan = fn (string $at, string $link = '') => $this->actingAs($this->admin)->post(route('admin.interviews.assign-mentor', $i), ['mentor_id' => $this->boss ??= $this->mentor()->id, 'scheduled_at' => $at, 'meeting_link' => $link])->assertSessionHasNoErrors();
        $plan('2026-12-18T10:00');
        $plan('2026-12-18T11:00'); // changed at once, before anything was sent: for the fellow it is simply booked
        $this->send();
        $plan('2026-12-18T11:00', 'https://meet.google.com/abc'); // only the link
        $this->send();
        $plan('2026-12-18T15:00', 'https://meet.google.com/abc');
        $this->send();
        $this->assertSame(['iks_interview_booked_1', 'iks_interview_moved_1'], $this->said());
        $this->assertSame('11:00', $this->gone()[0]['template']['components'][0]['parameters'][3]['text']);
    }

    protected ?int $boss = null;

    public function test_a_declined_update_does_not_sound_as_if_the_approval_was_gone(): void
    {
        $this->agree($this->fellow);
        $p = $this->work();
        $p->update(['status' => CurriculumStatus::COMPLETED, 'points_awarded' => 9, 'score_awarded' => 90]);
        $u = CurriculumSubmissionUpdate::create(['progress_id' => $p->id, 'fellow_id' => $this->fellow->id, 'status' => CurriculumSubmissionUpdate::PENDING, 'evidence' => [], 'previous_points' => 9, 'previous_score' => 90, 'submitted_at' => now()]);
        app(CurriculumService::class)->reviewUpdate($this->admin, $u, 'decline', ['feedback' => 'The first version is clearer.']);
        $this->send();

        $talk = Presentation::create(['fellow_id' => $this->fellow->id, 'track_id' => $this->track->id, 'title' => 'My talk', 'kind' => 'talk', 'description' => 'x', 'audience' => 'x', 'presented_at' => '2026-12-10', 'event_name' => 'E', 'summary' => 'S', 'slides_url' => 'https://example.com', 'status' => 'submitted', 'submitted_at' => now()]);
        app(PresentationService::class)->review($this->admin, $talk, 'reject', [], 'This is not your own work.');
        $this->send();
        $this->assertSame(['iks_work_checked_1', 'iks_work_checked_1'], $this->said());
    }

    public function test_approving_keeps_the_score_of_an_interview_and_undo_ends_the_cheering(): void
    {
        config(['whatsapp.mode' => 'off']);
        $this->lesson->update(['type' => 'mock_interview']);
        $p = $this->work();
        $p->update(['score_awarded' => 82, 'evidence' => ['interview' => ['score' => 82]]]);
        $send = ['decision' => 'approve', 'points' => 10, 'feedback' => 'Well done'];
        $this->actingAs($this->admin)->post(route('admin.curriculum.reviews.process', $p->id), $send)->assertSessionHasNoErrors();
        $this->assertSame(82, (int) $p->fresh()->score_awarded);
        $bell = Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_ACTIVITY_APPROVED)->sole();
        $this->assertStringContainsString('Score: 82/100', $bell->message);
        $this->post(route('admin.curriculum.reviews.undo', $p->id));
        $this->assertTrue($bell->fresh()->is_read);
        $good = collect(app(FellowBubble::class)->build($this->fellow->fresh())['groups'])->firstWhere('key', 'good')['rows'] ?? [];
        $this->assertEmpty(array_filter($good, fn ($r) => str_starts_with($r['title'], 'Approved')));

        $this->post(route('admin.curriculum.reviews.process', $p->id), $send);
        $this->assertSame(82, (int) $p->fresh()->score_awarded, 'also after undo and a second approval');

        // Work without a score says nothing about one.
        $q = $this->work('Without a score');
        $this->post(route('admin.curriculum.reviews.process', $q->id), $send);
        $this->assertStringNotContainsString('/100', Notification::where('user_id', $this->fellow->id)->where('title', 'Approved: Without a score')->sole()->message);
    }

    // ---- money -----------------------------------------------------------------------------------------------------

    protected function parts(): Fee
    {
        return app(FeeService::class)->assignFee(['fellow_id' => $this->fellow->id, 'title' => 'Internship fee', 'amount_total' => 30000, 'plan_type' => 'installments', 'installments_count' => 3,
            'installment_cadence' => 'monthly', 'first_due_date' => '2026-12-19', 'final_due_date' => '2027-02-19'], $this->admin);
    }

    protected function reminded(): int
    {
        $this->artisan('notices:ahead', ['what' => 'fees'])->assertSuccessful();

        return Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_FEE_DUE)->count();
    }

    public function test_nobody_is_reminded_of_a_part_they_have_paid(): void
    {
        $fee = $this->parts();
        // "Auto-allocate (Oldest First)", the first choice of the form, does not write the payment on a part.
        $this->actingAs($this->admin)->post(route('admin.fees.record-payment', $fee), ['amount' => 10000, 'method' => 'cash', 'payment_date' => '2026-12-15', 'installment_id' => '', 'notes' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->reminded());
    }

    public function test_nobody_is_reminded_while_the_team_checks_their_receipt(): void
    {
        $fee = $this->parts();
        $receipt = app(FeeService::class)->submitPaymentReceipt($fee, ['installment_id' => $fee->installments()->first()->id, 'amount' => 10000, 'method' => 'cash', 'payment_date' => '2026-12-15'], $this->fellow);
        $this->assertSame(0, $this->reminded());
        app(FeeService::class)->rejectPayment($receipt, $this->admin, 'The picture is too dark.');
        $this->assertSame(1, $this->reminded());
    }

    public function test_a_receipt_for_an_older_part_does_not_hide_the_next_one(): void
    {
        $fee = $this->parts();
        $this->travelTo('2027-01-16 08:00:00'); // part 1 is late, part 2 is due in 3 days
        [$one, $two] = $fee->installments()->orderBy('due_date')->get();
        $send = fn ($part) => app(FeeService::class)->submitPaymentReceipt($fee, ['installment_id' => $part->id, 'amount' => 10000, 'method' => 'cash', 'payment_date' => '2027-01-15'], $this->fellow);
        $receipt = $send($two);
        $this->assertSame(0, $this->reminded(), 'the receipt for this part is already here');
        app(FeeService::class)->rejectPayment($receipt, $this->admin, 'The picture is too dark.');
        $send($one);
        $this->assertSame(1, $this->reminded());
        $this->assertStringStartsWith('10 000 FCFA', Notification::where('type', Notification::TYPE_FEE_DUE)->sole()->title);
    }

    public function test_the_pages_about_money_stay_open_when_an_account_was_deleted(): void
    {
        $fee = $this->parts();
        $payment = app(FeeService::class)->recordPayment($fee, ['amount' => 5000, 'method' => 'cash', 'payment_date' => '2026-12-15'], $this->admin);
        $check = route('receipt.verify', $payment->fresh()->verify_uuid);
        $this->get($check)->assertOk();
        $this->fellow->delete();
        $this->get($check)->assertNotFound();
        $this->actingAs($this->admin);
        foreach ([route('admin.fees.index'), route('admin.fees.show', $fee), route('admin.payment-verifications.index', ['status' => 'verified']), route('admin.payment-verifications.show', $payment)] as $url) {
            $this->get($url)->assertOk()->assertSee('Ada Lovelace');
        }
        $this->assertSame(0, $this->reminded());
    }

    public function test_the_code_on_a_receipt_leads_to_its_own_page(): void
    {
        $payment = app(FeeService::class)->recordPayment($this->parts(), ['amount' => 5000, 'method' => 'cash', 'payment_date' => '2026-12-15'], $this->admin)->fresh();
        $code = app(\App\Services\AttestationPdfRenderer::class)->qrDataUri($payment->verify_url);
        $this->actingAs($this->admin)->get(route('admin.fees.receipt', $payment))->assertOk()->assertSee($code, false)->assertDontSee('api.qrserver.com')->assertSee('contact@i-nnovacmr.com');
        $this->get($payment->verify_url)->assertOk()->assertSee('Ada Lovelace');
    }

    public function test_every_payment_has_its_own_message_and_a_deleted_one_has_none(): void
    {
        $this->agree($this->fellow);
        $fee = $this->parts();
        $pay = fn (int $amount) => app(FeeService::class)->submitPaymentReceipt($fee, ['amount' => $amount, 'method' => 'cash', 'payment_date' => '2026-12-15'], $this->fellow);
        [$a, $b] = [$pay(10000), $pay(9000)];
        app(FeeService::class)->verifyPayment($a, $this->admin);
        app(FeeService::class)->rejectPayment($b, $this->admin, 'You sent the same receipt twice.');
        $this->send();
        $this->send();
        $this->assertSame(['iks_payment_received_1', 'iks_payment_refused_1'], $this->said());

        $c = app(FeeService::class)->recordPayment($fee->fresh(), ['amount' => 5000, 'method' => 'cash', 'payment_date' => '2026-12-15'], $this->admin);
        Notification::where('user_id', $this->fellow->id)->update(['is_read' => true, 'read_at' => now()]); // they have looked at the list
        app(FeeService::class)->deletePayment($c);
        $this->send();
        $this->assertCount(2, $this->gone());
        $this->assertSame(1, Notification::where('user_id', $this->fellow->id)->where('title', '✅ Payment received')->count());
    }

    // ---- the fellow's side -----------------------------------------------------------------------------------------

    public function test_a_yes_while_it_is_off_is_not_lost(): void
    {
        config(['whatsapp.mode' => 'off']);
        $this->actingAs($this->fellow)->post(route('portal.whatsapp'), ['answer' => 'yes', 'phone' => '677 12 34 56'])->assertSessionHas('info');
        $this->assertSame(0, WhatsAppContact::count());
        $this->assertFalse(FellowPrompt::where('fellow_id', $this->fellow->id)->where('key', 'whatsapp')->exists(), 'the question comes again');
        config(['whatsapp.mode' => 'on']);
        $this->post(route('portal.whatsapp'), ['answer' => 'no'])->assertSessionHas('success', 'No messages on WhatsApp. You can change this in your profile.');
        $this->assertTrue(FellowPrompt::where('fellow_id', $this->fellow->id)->where('key', 'whatsapp')->exists());
    }

    public function test_an_answer_read_in_the_bubble_is_not_sent(): void
    {
        $this->agree($this->fellow);
        $h = $this->help($this->fellow);
        app(HelpService::class)->answer($h, $this->admin, 'Look at chapter 2 again.');
        $w = $this->work();
        $this->review($w);
        $rows = collect($this->actingAs($this->fellow)->getJson(route('bubble.index'))->assertOk()->json('groups'))->flatMap(fn ($g) => $g['rows'])->pluck('key');
        foreach (['help:', 'fix:'] as $what) {
            $this->postJson(route('bubble.seen'), ['key' => $rows->first(fn ($k) => str_starts_with($k, $what))])->assertOk();
        }
        $this->assertSame(0, Notification::where('user_id', $this->fellow->id)->where('is_read', false)->count());
        $this->send();
        $this->assertSame([], $this->gone());
        $this->postJson(route('bubble.seen'), ['key' => 'note:1'])->assertUnprocessable();
    }

    public function test_a_tap_in_the_bell_does_not_hide_words_that_stand_nowhere_else(): void
    {
        config(['whatsapp.mode' => 'off']);
        $this->actingAs($this->admin)->post(route('admin.support.nudge', $this->fellow), ['message' => 'Please bring your laptop to the office on Friday morning.']);
        $this->review($this->work());
        [$team, $work] = [Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_SYSTEM_ANNOUNCEMENT)->sole(), Notification::where('user_id', $this->fellow->id)->where('type', Notification::TYPE_ACTIVITY_NEEDS_REVISION)->sole()];
        $this->actingAs($this->fellow)->get(route('notifications.open', $team))->assertRedirect();
        $this->get(route('notifications.open', $work))->assertRedirect();
        $this->assertSame([false, true], [$team->fresh()->is_read, $work->fresh()->is_read]);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Please bring your laptop to the office on Friday morning.');
        $this->assertTrue($team->fresh()->is_read);
    }

    public function test_the_pages_work_without_the_tables_and_the_support_link_never_opens_an_empty_page(): void
    {
        config(['whatsapp.mode' => 'off']);
        $this->actingAs($this->admin)->get(route('admin.support.index', ['tab' => 'whatsapp']))->assertOk()->assertSee("tab: 'risk'", false);
        foreach (['whatsapp_messages', 'whatsapp_contacts', 'whatsapp_states'] as $t) {
            Schema::drop($t);
        }
        $this->get(route('admin.support.index'))->assertOk();
        $this->get(route('admin.fellows.index'))->assertOk();
        $this->getJson(route('admin.bubble.index'))->assertOk();
        $this->get(route('admin.fellows.show', $this->fellow))->assertOk();
        $this->actingAs($this->fellow)->get(route('profile.edit'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }

    // ---- employers -------------------------------------------------------------------------------------------------

    public function test_the_page_of_a_switched_off_account_is_closed(): void
    {
        $this->fellow->update(['is_public' => true]);
        $url = route('public.profile.show', $this->fellow);
        $this->get($url)->assertOk();
        $this->fellow->update(['is_active' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_employers_only_reach_people_who_opened_their_page(): void
    {
        $boss = User::factory()->create(['role' => 'recruiter', 'name' => 'Rita Recruiter', 'company_name' => 'ACME', 'is_active' => true, 'profile_completed_at' => now()]);
        $boss->assignRole('recruiter');
        app(RecruiterService::class)->startTrial($boss);
        $new = $this->person('Nora Notyet', '677 55 55 55');
        $new->forceFill(['profile_completed_at' => null, 'is_public' => true])->save();
        $this->fellow->update(['is_public' => true]);
        app(RecruiterService::class)->addToShortlist($boss, $this->fellow, null);

        $this->actingAs($boss)->get(route('recruiter.marketplace.index'))->assertOk()->assertSee('Ada Lovelace')->assertDontSee('Nora Notyet');
        $this->get(route('recruiter.talent.show', $this->fellow))->assertOk();
        $this->get(route('recruiter.talent.show', $new))->assertNotFound();
        $this->post(route('recruiter.talent.shortlist', $new))->assertNotFound();
        $this->post(route('recruiter.talent.shortlist', $this->admin))->assertNotFound();
        $this->get(route('recruiter.shortlist.index'))->assertOk()->assertSee('Ada Lovelace');

        $this->fellow->update(['is_public' => false]);
        $this->get(route('recruiter.talent.show', $this->fellow))->assertNotFound();
        $this->get(route('recruiter.shortlist.index'))->assertOk()->assertDontSee('Ada Lovelace');
    }
}
