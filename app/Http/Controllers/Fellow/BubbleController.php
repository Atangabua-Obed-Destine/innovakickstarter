<?php

namespace App\Http\Controllers\Fellow;

use App\Http\Controllers\Controller;
use App\Models\FlashCard;
use App\Models\HelpRequest;
use App\Models\Notification;
use App\Services\Bubble\Bubble;
use App\Services\Bubble\FellowBubble;
use App\Services\FlashReviewService;
use App\Services\HelpService;
use App\Services\PracticeService;
use App\Support\LessonMarkdown;
use Illuminate\Http\Request;

/** The activity bubble of a fellow. While an admin views the account, everything can be seen and nothing is ticked. */
class BubbleController extends Controller
{
    public function index(Request $request, FellowBubble $bubble)
    {
        return response()->json($bubble->build($request->user()))->header('Cache-Control', 'no-store');
    }

    /** Put one row away: until tomorrow, or for good. */
    public function away(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:/^[a-z]+(:[\w-]+){0,3}$/'], 'tomorrow' => ['nullable', 'boolean']]);
        if (!$this->looking($request)) {
            Bubble::putAway($request->user(), $data['key'], $request->boolean('tomorrow') ? Bubble::tomorrow() : null);
            if (preg_match('/^note:(.+)$/', $data['key'], $m)) {
                Notification::where('user_id', $request->user()->id)->whereKey($m[1])->first()?->markAsRead();
            }
        }

        return response()->json(['ok' => true]);
    }

    /** An answer or an advice was opened in here: its notice in the bell is read too, and WhatsApp stays quiet. */
    public function seen(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80', 'regex:/^(help|fix):[\w-]+(:\d+)?$/']]);
        [$what, $id] = explode(':', $data['key']);
        if (!$this->looking($request)) {
            Notification::where('user_id', $request->user()->id)->where('is_read', false)->where(...($what === 'help' ? ['data->help_id', (int) $id] : ['data->progress_id', $id]))->update(['is_read' => true, 'read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Today's review questions, to answer inside the bubble. */
    public function cards(Request $request, FlashReviewService $review, PracticeService $practice)
    {
        $track = $request->user()->activeTrack()?->track;
        abort_unless($track, 404);

        return response()->json([
            'cards' => $review->todaysCards($request->user(), $track)->map(fn (FlashCard $c) => ['id' => $c->id, 'question' => (string) LessonMarkdown::render($c->question),
                'options' => array_map(fn ($o) => (string) LessonMarkdown::render($o), $c->options), 'url' => route('flash-review.answer', $c)])->values(),
            'streak' => $practice->stats($request->user(), $track)['streak'],
        ]);
    }

    /** "Thank you, that helps." */
    public function thanks(Request $request, HelpRequest $help, HelpService $service)
    {
        abort_unless($help->fellow_id === $request->user()->id && $help->status === 'answered', 403);
        $key = FellowBubble::answerKey($help);
        if (!$this->looking($request) && !Bubble::away($request->user())->has($key)) {
            Bubble::putAway($request->user(), $key);
            $service->thank($help);
        }

        return response()->json(['ok' => true]);
    }

    protected function looking(Request $request): bool
    {
        return $request->session()->has('impersonate_original_id');
    }
}
