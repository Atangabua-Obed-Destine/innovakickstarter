{{--
    What comes after this: the next open task of today. Every practice page ends with it, so there is always one clear next step.
    @param string|null $not the task the fellow is doing on this page (learn, review, practice, talk, words, base_camp, peer)
    @param array|null $go   another next step instead: icon, small, title, note, url, cta
--}}
@php
    $me = auth()->user();
    $go = $go ?? null;
    // Opened from a step of a lesson: the way goes back there.
    if (!$go && ($way = app(\App\Services\LessonToolService::class)->back(request()))) {
        $go = ['icon' => 'book', 'small' => $way['step'] ? 'Back to step ' . $way['step'] . ' of your lesson' : 'Back to your lesson', 'title' => $way['title'], 'note' => 'What you did here is already in it.', 'url' => $way['url'], 'cta' => 'Go back'];
    }
    if (!$go && ($t = app(\App\Services\TodayService::class)->after($me, (request()->attributes->get('activeTrack') ?? $me->primaryTrack)?->track, $not ?? null))) {
        $go = ['icon' => $t['icon'], 'small' => 'Next today, about ' . $t['minutes'] . ' minutes', 'title' => $t['title'], 'note' => $t['note'], 'url' => $t['url'], 'cta' => $t['cta']];
    }
    $go ??= ['icon' => 'home', 'small' => 'Nothing left for today', 'title' => 'Your day is complete', 'note' => 'Rest, or go a little further in your lesson.', 'url' => route('dashboard'), 'cta' => 'Home'];
@endphp
<a class="box onward onward--big" href="{{ $go['url'] }}">
    <span class="onward__i">@include('portal.i', ['i' => $go['icon'], 'ic' => 'i--l'])</span>
    <span class="onward__t"><small>{{ $go['small'] }}</small><b>{{ $go['title'] }}</b><span>{{ $go['note'] }}</span></span>
    <span class="onward__go">{{ $go['cta'] }} @include('portal.i', ['i' => 'arrow'])</span>
</a>
