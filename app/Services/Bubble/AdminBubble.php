<?php

namespace App\Services\Bubble;

use App\Models\Activity;
use App\Models\CurriculumSubmissionUpdate;
use App\Models\FeePayment;
use App\Models\FellowActivityDay;
use App\Models\FellowCurriculumProgress;
use App\Models\FellowNote;
use App\Models\FellowTrack;
use App\Models\HelpRequest;
use App\Models\InternshipAttestation;
use App\Models\InternshipProfile;
use App\Models\InterviewSession;
use App\Models\Notification;
use App\Models\Presentation;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsAppContact;
use App\Services\WhatsApp\Notices;
use App\Services\WhatsApp\Texts;
use App\Support\WhatsApp;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the bubble tells the team: fellows who wait for an answer, everything else that waits (oldest first),
 * who to write to today, and who came back. The numbers are the ones of the menu.
 */
class AdminBubble
{
    /** Something that waits this many days is marked. */
    protected const LONG = 3;

    public function __construct(protected ReachOut $reach) {}

    public function build(User $admin): array
    {
        $away = Bubble::away($admin);
        $next = $this->reach->next($away);
        $groups = Bubble::groups([
            'now' => ['Waiting for you', [...$this->questions(), ...$this->chats(), ...$this->followUps(), ...$this->queues($away)]],
            'reach' => ['Write to them today', $next['rows']->map(fn ($r) => Bubble::row("reach:{$r['fellow']->id}", 'users', $r['fellow']->name, implode('. ', $r['why']) . '.', 'Write',
                ['view' => 'write', 'later' => 'Tomorrow', 'data' => ['id' => $r['fellow']->id, 'name' => $r['fellow']->name]]))->all()],
            'good' => ['Good news', [...$this->back(), ...$this->good($admin)]],
        ], $away);
        $needs = count(collect($groups)->firstWhere('key', 'now')['rows'] ?? []);
        $here = User::role('fellow')->whereIn('id', Bubble::here(User::role('fellow')->pluck('id')))->orderBy('name')->limit(12)->get(['id', 'name']);
        $today = FellowActivityDay::whereDate('day', now()->toDateString())->get(['fellow_id', 'kinds']);

        return [
            'on' => true, 'poll' => Bubble::POLL, 'needs' => $needs, 'left' => 0, 'done' => 0, 'total' => 0, 'groups' => $groups, 'hello' => !$away->has('hello'),
            'here' => $here->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'first' => Bubble::first($u->name), 'sign' => self::initials($u->name)])->all(),
            'pulse' => $today->isEmpty() ? 'No fellow has done anything yet today.' : self::count($today->count(), 'fellow') . ' active today, ' . self::count((int) $today->sum(fn ($d) => $d->kinds['submit'] ?? 0), 'piece', 'pieces') . ' of work sent.',
            'support' => $next['total'], // how many fellows have a sign, for the link to the support page
        ];
    }

    /** Questions to the team: the one that waits longest first. */
    protected function questions(): array
    {
        return HelpRequest::with('fellow:id,name', 'activity:id,title')->where('status', 'open')->whereHas('fellow')->oldest()->limit(6)->get()
            ->map(fn ($h) => Bubble::row("ask:{$h->id}", 'help', Bubble::first($h->fellow->name) . ' asks for help', $h->question, 'Answer', ['view' => 'reply', 'since' => Bubble::ago($h->created_at), 'hot' => $this->long($h->created_at), 'data' => [
                'id' => $h->fellow_id, 'name' => $h->fellow->name, 'question' => $h->question, 'lesson' => $h->activity?->title, 'when' => $h->created_at->diffForHumans(),
                'send' => route('admin.bubble.reply', $h), 'open' => route('admin.fellows.show', $h->fellow_id),
            ]]))->all();
    }

    /** People who wrote to our WhatsApp number and have no answer yet. The bubble is on every page of the team: trouble here never closes it. */
    protected function chats(): array
    {
        try {
            return $this->waitingChats();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    protected function waitingChats(): array
    {
        return WhatsAppContact::waiting()->with(['user:id,name', 'messages' => fn ($q) => $q->where('direction', 'in')->where('status', 'received')->oldest('id')])->oldest('last_in_at')->limit(6)->get()
            ->map(function ($c) {
                $name = $c->user?->name ?? ($c->name ?: '+' . $c->number);
                $said = $c->messages->pluck('body')->implode("\n");
                $at = $c->messages->first()->created_at;
                $last = $c->messages->last()->id; // a new message is a new row: it is announced again, and an answer only counts for what was on the screen
                $more = ['since' => Bubble::ago($at), 'hot' => $this->long($at)];

                return Bubble::row("chat:{$c->id}:{$last}", 'talk', Bubble::first($name) . ' wrote on WhatsApp', $said, $c->canWrite() ? 'Answer' : 'Open', $more + ($c->canWrite() ? ['view' => 'reply', 'data' => [
                    'id' => $c->user_id, 'name' => $name, 'question' => $said, 'lesson' => null, 'when' => $at->diffForHumans(), 'min' => 2, 'chat' => true, 'draft' => "chat-{$c->id}",
                    'send' => route('admin.bubble.chat', [$c, 'upto' => $last]), 'open' => route('admin.support.index', ['tab' => 'whatsapp']) . '#chat-' . $c->id,
                ]] : ['url' => route('admin.support.index', ['tab' => 'whatsapp']) . '#chat-' . $c->id]));
            })->all();
    }

    /** Follow-ups that are due. When the fellow did something since the note, it says so: often that is the answer. */
    protected function followUps(): array
    {
        $notes = FellowNote::with('fellow:id,name', 'author:id,name')->openFollowUps()->whereDate('follow_up_on', '<=', today())->whereHas('fellow')->orderBy('follow_up_on')->limit(6)->get();
        $active = FellowActivityDay::whereIn('fellow_id', $notes->pluck('fellow_id'))->orderByDesc('day')->get(['fellow_id', 'day', 'updated_at'])->groupBy('fellow_id');

        return $notes->map(function ($n) use ($active) {
            $since = $active->get($n->fellow_id)?->first(fn ($d) => $d->updated_at->gt($n->created_at));

            return Bubble::row("follow:{$n->id}", 'calendar', 'Follow up: ' . $n->fellow->name, $since ? 'Active again since your note. ' . $n->body : $n->body, 'Look', ['view' => 'follow', 'since' => Bubble::ago($n->follow_up_on), 'hot' => $n->isOverdue(), 'data' => [
                'id' => $n->fellow_id, 'name' => $n->fellow->name, 'body' => $n->body, 'by' => $n->author?->name, 'when' => $n->created_at->format('j F'), 'active' => $since ? Bubble::ago($since->day) : null,
                'send' => route('admin.bubble.follow', $n), 'open' => route('admin.fellows.show', $n->fellow_id),
            ]]);
        })->all();
    }

    /** One row for each pile, with its size and its oldest piece; the pile that waits longest first. */
    protected function queues(Collection $away): array
    {
        // A pile that was put away stays away while it does not grow.
        $kept = $away->keys()->filter(fn ($k) => str_starts_with($k, 'pile:'))->mapWithKeys(fn ($k) => [explode(':', $k)[1] => (int) explode(':', $k)[2]]);
        $piles = [
            // key, icon, one, many, query, column of the date, page of one, page of all
            ['work', 'paper', 'piece of work to read', 'pieces of work to read', FellowCurriculumProgress::where('status', 'under_review'), 'submitted_at', 'admin.curriculum.reviews.show', 'admin.curriculum.reviews'],
            ['updates', 'swap', 'update to approved work', 'updates to approved work', CurriculumSubmissionUpdate::pending(), 'submitted_at', 'admin.curriculum.updates.show', 'admin.curriculum.reviews'],
            ['activities', 'check', 'activity to check', 'activities to check', Activity::where('status', 'pending'), 'created_at', 'admin.activities.review', 'admin.activities.queue'],
            ['presentations', 'play', 'presentation to look at', 'presentations to look at', Presentation::where('status', 'submitted'), 'submitted_at', 'admin.presentations.show', 'admin.presentations.index'],
            ['enrolments', 'user', 'request to join a track', 'requests to join a track', FellowTrack::where('status', 'pending'), 'created_at', 'admin.track-enrollments.show', 'admin.track-enrollments.index'],
            ['internships', 'bag', 'internship to check', 'internships to check', InternshipProfile::where('status', 'pending')->whereHas('fellow', fn ($u) => $u->whereNotNull('onboarding_completed_at')), 'created_at', 'admin.internships.show', 'admin.internships.index'],
            ['payments', 'wallet', 'payment to check', 'payments to check', FeePayment::where('status', 'submitted'), 'created_at', 'admin.payment-verifications.show', 'admin.payment-verifications.index'],
            ['interviews', 'mic', 'interview without an interviewer', 'interviews without an interviewer', InterviewSession::where('mode', 'human')->whereNull('interviewer_id')->where('status', 'scheduled'), 'created_at', 'admin.interviews.show', 'admin.interviews.index'],
            ['attestations', 'award', 'attestation to finish', 'attestations to finish', InternshipAttestation::draft(), 'created_at', 'admin.attestations.show', 'admin.attestations.index'],
            ['plans', 'building', 'recruiter plan to confirm', 'recruiter plans to confirm', Subscription::pending()->whereHas('recruiter'), 'created_at', null, 'admin.subscriptions.index'],
        ];
        $rows = [];
        foreach ($piles as [$key, $icon, $one, $many, $query, $date, $show, $all]) {
            $count = (clone $query)->count();
            if (!$count || $count <= ($kept[$key] ?? 0)) {
                continue;
            }
            $first = $query->orderByRaw("{$date} is null")->orderBy($date)->first();
            $at = $first->{$date} ? Carbon::parse($first->{$date}) : null;
            $rows[] = [$at?->timestamp ?? PHP_INT_MAX, Bubble::row("pile:{$key}:{$count}", $icon, "{$count} " . ($count === 1 ? $one : $many), $at ? ($count === 1 ? 'From ' : 'The oldest is from ') . Bubble::ago($at) . '.' : null,
                $count === 1 ? 'Open' : 'Open the oldest', ['url' => $show ? route($show, $first) : route($all), 'all' => $count > 1 && $show ? route($all) : null, 'hot' => $this->long($at), 'later' => 'Tomorrow'])];
        }
        usort($rows, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_column($rows, 1);
    }

    protected function back(): array
    {
        return $this->reach->back()->take(3)->map(fn ($b) => Bubble::row($b['key'], 'heart', Bubble::first($b['fellow']->name) . ' is back', 'Active ' . Bubble::ago($b['active']) . '. The team wrote ' . Bubble::ago($b['wrote']) . '.', 'Say hello',
            ['view' => 'write', 'later' => 'Nice!', 'cheer' => true, 'data' => ['id' => $b['fellow']->id, 'name' => $b['fellow']->name, 'back' => true]]))->all();
    }

    /** A thank-you from a fellow. */
    protected function good(User $admin): array
    {
        return $admin->unreadNotifications()->where('type', Notification::TYPE_ACHIEVEMENT)->where('created_at', '>=', now()->subDays(14))->latest()->limit(3)->get()
            ->map(fn ($n) => Bubble::row("note:{$n->id}", 'heart', Bubble::plain($n->title), Bubble::plain($n->message), 'Open', ['url' => $n->action_url ?: route('notifications.index'), 'later' => 'Nice!', 'cheer' => true]))->all();
    }

    /** One fellow, as the bubble shows them before the admin writes. */
    public function person(User $fellow, User $admin, array $signals, bool $back = false): array
    {
        $last = FellowActivityDay::where('fellow_id', $fellow->id)->max('day');

        return [
            'id' => $fellow->id, 'name' => $fellow->name, 'sign' => self::initials($fellow->name), 'track' => $fellow->primaryTrack?->track?->name, 'here' => (bool) Bubble::here([$fellow->id]),
            'last' => $last ? 'Last active ' . Bubble::ago(Carbon::parse($last)) : 'No activity yet', 'why' => array_map(fn ($s) => $s['label'] . ': ' . $s['detail'], array_slice($signals, 0, 4)),
            'draft' => $back ? 'Hello ' . Bubble::first($fellow->name, 'there') . ', it is good to see you back. Well done! What are you working on now, and can I help with something?' : $this->reach->draft($fellow, $admin, $signals),
            'notices' => Notices::offered() && Texts::isOn('team_message') && WhatsAppContact::where('user_id', $fellow->id)->agreed()->whereNull('problem')->exists(), // the message also reaches their WhatsApp
            'whatsapp' => WhatsApp::link($fellow->phone), 'send' => route('admin.bubble.write', $fellow), 'open' => route('admin.fellows.show', $fellow),
        ];
    }

    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name)) ?: [];

        return Str::upper(mb_substr($words[0] ?? '?', 0, 1) . mb_substr($words[1] ?? '', 0, 1));
    }

    protected function long(?\Carbon\CarbonInterface $at): bool
    {
        return $at !== null && $at->lt(now()->subDays(self::LONG));
    }

    protected static function count(int $n, string $one, ?string $many = null): string
    {
        return $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
    }
}
