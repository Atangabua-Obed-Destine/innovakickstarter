<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppState;
use App\Services\Integrations\IntegrationSettings;
use App\Services\WhatsApp\Meta;
use App\Services\WhatsApp\Notices;
use App\Services\WhatsApp\Outbox;
use App\Services\WhatsApp\Setup;
use App\Services\WhatsApp\Texts;
use App\Support\PortalAccess;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → WhatsApp: connect it step by step, choose the notices, see what was sent. Answers are on the Support page. */
class WhatsAppController extends Controller
{
    protected const TABS = ['setup', 'texts', 'log'];

    /** Steps that a test on the team's own phones does not need yet. */
    protected const AFTER_TEST = ['card', 'published', 'texts', 'try', 'on'];

    public function __construct(protected Setup $setup, protected IntegrationSettings $settings, protected Notices $notices) {}

    public function index(Request $request): View
    {
        $steps = $this->setup->steps();
        $next = array_search(false, $steps, true) ?: null;
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : ($next ? 'setup' : 'texts');

        return view('admin.whatsapp.index', [
            'tab' => $tab, 'steps' => $steps, 'next' => $next, 'mode' => Meta::mode(), 'rows' => $this->settings->status('whatsapp'),
            'phone' => (array) WhatsAppState::read('phone', []), 'paused' => Meta::mode() === 'off' ? null : WhatsAppState::read('paused'),
            'texts' => $this->setup->texts(), 'switches' => Texts::switches(), 'payMore' => (bool) WhatsAppState::read('pay_more', false),
            'word' => $this->setup->verifyWord(), 'verified' => (bool) WhatsAppState::read('verified_at'), 'connected' => (bool) WhatsAppState::read('subscribed_at'),
            'arrived' => $this->setup->reachedTeam(), 'answered' => $this->setup->heardFromTeam(), 'me' => $request->user(), 'mine' => WhatsAppContact::where('user_id', $request->user()->id)->first(),
            'counts' => $this->counts(), 'people' => $this->people(),
            'example' => WhatsAppMessage::where('sent_by', $request->user()->id)->where('key', 'like', 'try:%')->latest('id')->first(),
            'log' => $tab === 'log' ? WhatsAppMessage::with('contact.user:id,name', 'sender:id,name')->latest('id')->paginate(40)->withQueryString() : null,
        ]);
    }

    /** The last 30 days, without the examples the team sent to itself. */
    protected function counts(): array
    {
        $out = fn () => WhatsAppMessage::where('direction', 'out')->where('created_at', '>=', now()->subDays(30))->where(fn ($q) => $q->whereNull('key')->orWhere('key', 'not like', 'try:%'));

        return [
            'sent' => $out()->whereNotNull('sent_at')->count(),
            'arrived' => $out()->where(fn ($q) => $q->whereNotNull('delivered_at')->orWhereNotNull('read_at'))->count(),
            'opened' => $out()->where(fn ($q) => $q->whereNotNull('read_at')->orWhereNotNull('opened_at'))->count(),
            'seen' => $out()->where('reason', 'seen')->count(),
            'failed' => $out()->where(fn ($q) => $q->where('status', 'failed')->orWhereIn('reason', WhatsAppMessage::LOST))->count(),
            'waiting' => $out()->where('status', 'waiting')->count(),
        ];
    }

    /** How many fellows with an open portal said yes, stopped, or cannot be reached. */
    protected function people(): array
    {
        $open = User::role('fellow')->where('is_active', true)->get()->filter(fn ($u) => PortalAccess::isOpen($u));
        $contacts = WhatsAppContact::whereIn('user_id', $open->pluck('id'))->get();

        return ['open' => $open->count(), 'yes' => $contacts->filter->agrees()->count(), 'stopped' => $contacts->filter(fn ($c) => $c->stopped_at)->count(),
            'nophone' => $open->filter(fn ($u) => !WhatsApp::digits($u->phone))->count(), 'problem' => $contacts->filter(fn ($c) => $c->agrees() && $c->problem)->count()];
    }

    /** One or more of the keys; the others stay as they are. */
    public function keys(Request $request): RedirectResponse
    {
        $request->merge(['values' => array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) $request->input('values', []))]);
        $rules = collect(IntegrationSettings::fields('whatsapp'))->except('whatsapp_mode')->mapWithKeys(fn ($f, $k) => ["values.{$k}" => 'nullable|' . $f['rules']])->all();
        $values = $request->validate(['values' => ['required', 'array']] + $rules, [
            'values.whatsapp_phone_number_id.*' => 'This is a long number without spaces. Copy it again from Meta: it stands under "Phone number ID".',
            'values.whatsapp_account_id.*' => 'This is a long number without spaces. Copy it again from Meta.',
            'values.whatsapp_token.*' => 'This does not look like the access key. It is long and starts with EAA.',
            'values.whatsapp_app_secret.*' => 'This does not look like the app secret. It has 32 letters and numbers.',
        ])['values'];
        if (!empty($values['whatsapp_phone_number_id']) && $values['whatsapp_phone_number_id'] === ($values['whatsapp_account_id'] ?? null)) {
            return $this->back($request, 'error', 'Both boxes have the same number. They are two different ones: copy them again.')->withInput();
        }
        $changed = array_keys($this->save($request, $values));
        $this->setup->changed($changed);
        // "Save and test" also tests when the key is the same: something may have been repaired at Meta meanwhile.
        if (($request->input('at') === 'token' || array_intersect($changed, ['whatsapp_phone_number_id', 'whatsapp_account_id', 'whatsapp_token'])) && Meta::hasKeys()) {
            $why = $this->setup->look();

            return $why ? $this->back($request, 'error', "Saved, but it does not work yet. {$why}") : $this->back($request, 'success', 'Saved, and it works: Meta knows our number.');
        }

        return $this->back($request, 'success', $changed ? 'Saved.' : 'Nothing changed.');
    }

    /** IntegrationSettings::save() clears plain fields that are missing, so the current ones go along. */
    protected function save(Request $request, array $values): array
    {
        $now = collect($this->settings->status('whatsapp'))->reject(fn ($r) => !empty($r['secret']))->map(fn ($r) => $r['value'])->all();

        return $this->settings->save('whatsapp', array_filter($values, fn ($v) => $v !== null && $v !== '') + $now, [], $request->user());
    }

    public function check(Request $request): RedirectResponse
    {
        $held = Meta::mode() !== 'off' && WhatsAppState::read('paused');
        if ($why = $this->setup->look()) {
            return $this->back($request, 'error', $why);
        }
        if ($held) {
            WhatsAppMessage::where('status', 'waiting')->whereNotNull('error_code')->update(['send_after' => now()]);

            return $this->back($request, 'success', 'Meta knows our number. What waits is tried again within a minute, or in the morning when it is night. If Meta refuses it again, you see it here.');
        }

        return $this->back($request, 'success', 'Asked Meta: everything here is up to date.');
    }

    public function tick(Request $request): RedirectResponse
    {
        $data = $request->validate(['step' => ['required', 'in:' . implode(',', Setup::TICKS)], 'done' => ['required', 'boolean']]);
        WhatsAppState::write('ticks', [$data['step'] => (bool) $data['done']] + (array) WhatsAppState::read('ticks', []));

        return $this->back($request);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits:6']], ['pin.*' => 'The PIN has 6 digits.']);
        $why = Meta::hasKeys() ? $this->setup->register($data['pin']) : 'Do steps 3 and 4 first.';

        return $why ? $this->back($request, 'error', $why) : $this->back($request, 'success', 'The number is ready to send. Keep the PIN in a safe place.');
    }

    public function connect(Request $request): RedirectResponse
    {
        $why = Meta::hasKeys() && filled(config('whatsapp.account_id')) ? $this->setup->subscribe() : 'Do steps 3 and 4 first.';

        return $why ? $this->back($request, 'error', $why) : $this->back($request, 'success', 'Connected: Meta reports to InnovaKickstarter now.');
    }

    public function word(Request $request): RedirectResponse
    {
        $this->setup->verifyWord(true);

        return $this->back($request, 'warning', 'There is a new verify token. Copy it to Meta again (step 7).');
    }

    public function texts(Request $request): RedirectResponse
    {
        @set_time_limit(300);
        if (!Meta::hasKeys() || blank(config('whatsapp.account_id'))) {
            return $this->back($request, 'error', 'Do steps 3 and 4 first.');
        }
        ['sent' => $sent, 'why' => $why] = $this->setup->sendTexts(\App\Support\Portals::link(\App\Support\Portals::APP));
        $said = $sent ? "{$sent} " . ($sent === 1 ? 'text is' : 'texts are') . ' at Meta now. It reads them within a day, most often within minutes.' : 'Meta has all the texts already.';

        return $why ? $this->back($request, 'error', ($sent ? $said . ' The others did not go: ' : '') . $why) : $this->back($request, 'success', $said);
    }

    /** What goes to WhatsApp. */
    public function switches(Request $request): RedirectResponse
    {
        $on = (array) ($request->validate(['on' => ['nullable', 'array'], 'on.*' => ['in:' . implode(',', array_keys(Texts::GROUPS))]])['on'] ?? []);
        WhatsAppState::write('notices', collect(Texts::GROUPS)->map(fn ($g, $k) => in_array($k, $on, true))->all());
        WhatsAppState::write('pay_more', $request->boolean('pay_more'));

        return $this->back($request, 'success', 'Saved.');
    }

    /** My own number, for the test and for "a fellow asks for help". */
    public function phone(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], ['phone.*' => 'Write your WhatsApp number, for example 6 77 12 34 56.']);
        if (!WhatsApp::digits($data['phone'])) {
            return $this->back($request, 'error', 'This is not a mobile number. Example: 6 77 12 34 56, or +33 6 12 34 56 78 from another country.')->withInput();
        }
        $user = $request->user();
        $user->update(['phone' => $data['phone']]);
        $contact = WhatsAppContact::of($user);
        if ($request->boolean('agree')) {
            $this->notices->agree($user, 'team');
        } elseif ($contact->agrees()) {
            $this->notices->stop($contact);
        }

        return $this->back($request, 'success', 'Your number is saved.');
    }

    public function example(Request $request): RedirectResponse
    {
        $kind = $request->validate(['kind' => ['required', 'in:' . implode(',', array_keys(Texts::ALL))]])['kind'];
        if (!WhatsApp::digits($request->user()->phone)) {
            return $this->back($request, 'error', 'Save your own number first.');
        }
        $reply = $this->setup->example($request->user(), $kind);

        return $reply->ok ? $this->back($request, 'success', 'Sent. Look at your phone.') : $this->back($request, 'error', $reply->whyNow());
    }

    /** Off, test, on. */
    public function mode(Request $request): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', 'in:off,test,on']])['mode'];
        $steps = $this->setup->steps();
        $needed = ['off' => [], 'test' => array_diff_key($steps, array_flip(self::AFTER_TEST)), 'on' => array_diff_key($steps, ['on' => 1])][$mode];
        if (($open = array_search(false, $needed, true)) !== false) {
            return $this->back($request, 'error', 'Not yet: step ' . (array_search($open, array_keys($steps), true) + 1) . ' is still open.');
        }
        $this->save($request, ['whatsapp_mode' => $mode]);

        return $this->back($request, 'success', ['off' => 'WhatsApp is off. Nothing is sent.', 'test' => 'Test: only people of the team get messages.',
            'on' => 'WhatsApp is on. Fellows are asked on their next visit, and only those who say yes get messages.'][$mode]);
    }

    // ------------------------------------------------------------------ the answers on the Support page

    public function answer(Request $request, WhatsAppContact $contact, Outbox $outbox): RedirectResponse
    {
        $text = trim((string) $request->input('text'));
        if (mb_strlen($text) < 2 || mb_strlen($text) > 3000) {
            return $this->chat($contact)->withInput(['chat' => $contact->id, 'text' => $text])->with('error', mb_strlen($text) < 2 ? 'Write your answer first.' : 'Your answer is too long: 3,000 letters at most.');
        }
        $reply = $outbox->answer($contact, $request->user(), $text, $request->integer('upto') ?: null);
        if (!$reply->ok) {
            return $this->chat($contact)->withInput(['chat' => $contact->id, 'text' => $text])->with('error', 'Not sent. ' . $reply->whyNow());
        }

        return $this->chat($contact)->with('success', 'Sent to ' . $contact->label() . ' on WhatsApp.' . ($this->wroteAgain($contact) ? ' They wrote again in the meantime: read it below.' : ''));
    }

    public function done(Request $request, WhatsAppContact $contact, Outbox $outbox): RedirectResponse
    {
        $outbox->handled($contact, $request->user(), $request->integer('upto') ?: null);

        return $this->wroteAgain($contact) ? $this->chat($contact)->with('success', 'Put away. But they wrote again in the meantime: read it below.') : $this->chat($contact)->with('success', 'Put away.');
    }

    /** Somebody asked the team, here or on the phone, to get no more messages. Only the person can say yes again. */
    public function stop(Request $request, WhatsAppContact $contact): RedirectResponse
    {
        $this->notices->stopNumber($contact);
        $to = $request->input('from') === 'fellow' ? back() : $this->chat($contact);

        return $to->with('success', 'No more notices on WhatsApp for ' . $contact->label() . '. Only they can switch them on again.');
    }

    protected function wroteAgain(WhatsAppContact $contact): bool
    {
        return $contact->messages()->where('direction', 'in')->where('status', 'received')->exists();
    }

    /** Back to this person's chat on the Support page. */
    protected function chat(WhatsAppContact $contact): RedirectResponse
    {
        return redirect()->to(route('admin.support.index', ['tab' => 'whatsapp']) . '#chat-' . $contact->id);
    }

    protected function back(Request $request, ?string $type = null, ?string $text = null): RedirectResponse
    {
        $tab = in_array($request->input('tab'), self::TABS, true) ? ['tab' => $request->input('tab')] : [];
        $at = (string) $request->input('at');
        $at = preg_match('/^[a-z]{2,20}$/', $at) ? $at : '';
        $to = redirect()->to(route('admin.whatsapp.index', $tab) . ($at !== '' ? '#' . $at : ''))->with('wa_at', $at);

        return $type ? $to->with($type, $text) : $to;
    }
}
