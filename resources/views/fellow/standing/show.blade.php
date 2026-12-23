{{-- The weekly bar: three small targets, what each day gave, and what happens after a missed week. --}}
@extends('layouts.app')

@section('title', 'Weekly bar')

@php
    $fee = number_format($settings['fee']) . ' FCFA';
    $says = [
        'good' => ['s-done', 'In good standing'], 'warning' => ['s-go', 'Warning'], 'hold' => ['s-back', 'On hold'], 'at_risk' => ['s-back', 'Final warning'],
    ][$state];
    $does = [
        'active' => ['flame', 'Learn on ' . $settings['active_days'] . ' days', 'A lesson step, a review, practice or a question to the mentor. Logging in is not enough.', route('today.next'), 'Next task'],
        'practice' => ['code', 'Practise on ' . $settings['practice_days'] . ' days', 'Daily review, Practice Lab, a case, typing or Base Camp.', route('practice.index'), 'Practise'],
        'progress' => ['book', 'Move your road forward ' . ($settings['progress_actions'] === 1 ? 'once' : $settings['progress_actions'] . ' times'), 'Start a lesson, tick its steps or send work.', route('curriculum.index'), 'Open a lesson'],
    ];
    $days = collect(range(0, 6))->map(fn ($i) => $week['week_start']->copy()->addDays($i));
    $end = $week['week_start']->copy()->endOfWeek();
    $online = app(\App\Services\Payment\FapshiClient::class)->blocker() === null;
@endphp

@section('content')
<div class="page">
    <header class="ph"><div><h1>Weekly bar</h1><p>Three small targets, from Monday to Sunday. They keep your rhythm, also in a busy week.</p></div>
        <div class="ph__go"><span class="state {{ $says[0] }}">{{ $says[1] }}</span></div></header>

    @unless($week['enabled'])
        <div class="note note--info">@include('portal.i', ['i' => 'calendar'])<div><p><b>Counting starts on {{ $week['starts_on']->format('j F Y') }}.</b> Use the weeks before to build the habit. Nothing you miss now counts.</p></div></div>
    @endunless
    @if($state === 'warning')
        <div class="note note--warn">@include('portal.i', ['i' => 'alert'])<div><p><b>You missed last week.</b> Meet the bar this week and the warning is gone.{{ $settings['fee'] > 0 ? " A second week in a row costs {$fee} and puts your progress on hold." : '' }}</p></div></div>
    @elseif($state === 'at_risk')
        <div class="note note--bad">@include('portal.i', ['i' => 'alert'])<div><p><b>You missed several weeks in a row.</b> The team will look at your place in the program. Write to them today: they would rather help you than lose you.</p></div><a class="b" href="{{ route('help.index') }}">Write to the team</a></div>
    @endif

    @if($penalties->isNotEmpty())
        <section class="box">
            <div class="box__head"><h2>Your progress is on hold</h2></div>
            <p class="box__in muted" style="padding-bottom:4px">You can still learn, review and ask for help. Lessons, interviews and races start again {{ $online ? 'a few minutes after you pay with MTN Mobile Money or Orange Money' : 'when your payment is confirmed' }}. Were you ill or without internet, or did your family need you? Tell the team: they can take the penalty away.</p>
            <ul class="rows">@foreach($penalties as $p)<li><div class="rows__r"><span class="rows__i">@include('portal.i', ['i' => 'wallet'])</span><span class="rows__t"><b>{{ number_format((float) $p->balance) }} FCFA</b><small>{{ $p->title }}</small></span><a class="b b--main" href="{{ route('fees.show', $p) }}">Pay now</a></div></li>@endforeach
                <li><a class="rows__r" href="{{ route('help.index') }}"><span class="rows__i">@include('portal.i', ['i' => 'help'])</span><span class="rows__t"><b>I had a serious reason</b><small>Write to the team</small></span>@include('portal.i', ['i' => 'right'])</a></li></ul>
        </section>
    @endif

    <div class="two">
        <div><section class="box">
            <div class="box__head"><h2>{{ $week['met'] ? 'This week is done' : 'This week' }}</h2><span class="end faint">{{ $week['week_start']->format($week['week_start']->month === $end->month ? 'j' : 'j F') }} to {{ $end->format('j F') }}, {{ $week['days_left'] === 1 ? 'last day' : $week['days_left'] . ' days left' }}</span></div>
            @if($week['met'])
                <div class="wonit"><span aria-hidden="true">@include('landing.kick', ['id' => 'met', 'full' => true])</span><p><b>You met the bar.</b> Everything you do until Sunday is extra.</p></div>
            @endif
            <ul class="rows">
                @foreach($week['items'] as $item)
                    @php [$icon, $what, $how, $url, $cta] = $does[$item['key']]; $n = max(1, $item['need']); @endphp
                    <li><div class="rows__r bar-r"><span class="rows__i {{ $item['met'] ? 'is-done' : '' }}">@include('portal.i', ['i' => $item['met'] ? 'check' : $icon])</span>
                        <span class="rows__t"><b>{{ $what }}</b><small>{{ $item['need'] === 0 ? 'Nothing is open for you to work on, so this one is free this week.' : $how }}</small></span>
                        @if($item['need'] > 0)<span class="dabs" role="img" aria-label="{{ min($item['have'], $item['need']) }} of {{ $item['need'] }}">@for($k = 0; $k < $n; $k++)<i class="{{ $k < $item['have'] ? 'is-on' : '' }}">@if($k < $item['have'])@include('portal.i', ['i' => 'check'])@endif</i>@endfor</span>@endif
                        @if(!$item['met'])<a class="b {{ $loop->first || $week['items'][0]['met'] ? 'b--main' : '' }}" href="{{ $url }}">{{ $cta }}</a>@endif</div></li>
                @endforeach
            </ul>
            <ol class="seven">
                @foreach($days as $d)
                    @php $kinds = $week['by_day'][$d->toDateString()] ?? null; $did = collect(array_keys($kinds ?? []))->map(fn ($k) => \App\Services\HomeService::DID[$k] ?? null)->filter()->unique(); @endphp
                    <li class="{{ $kinds ? 'is-on' : '' }} {{ $d->isToday() ? 'is-now' : '' }} {{ $d->isFuture() ? 'is-far' : '' }}" data-tip="{{ $d->format('l') }}: {{ $kinds ? $did->implode(', ') : ($d->isFuture() ? 'still to come' : ($d->isToday() ? 'nothing yet' : 'nothing')) }}"><small>{{ $d->format('D') }}</small><i>@if($kinds)@include('portal.i', ['i' => 'flame'])@else{{ $d->format('j') }}@endif</i><span>{{ $did->take(2)->implode(', ') }}</span></li>
                @endforeach
            </ol>
        </section></div>

        <aside>
            @if($history->isNotEmpty())
                <section class="box box__in">
                    <h2 class="h2">Past weeks</h2>
                    <ul class="wks">@foreach($history->reverse() as $h)
                        @php $is = $h->exempt ? 'free' : ($h->met ? 'met' : 'miss'); $end = ['warning' => ', a warning', 'fee' => ', a penalty', 'final' => ', a final warning'][$h->action] ?? ''; @endphp
                        <li class="is-{{ $is }}" tabindex="0" data-tip="{{ $h->week_start->format('j M') }}: {{ ['free' => 'excused by the team', 'met' => 'met', 'miss' => 'missed' . $end][$is] }}. {{ $h->active_days }} active, {{ $h->practice_days }} practice{{ $h->progress_waived ? '' : ', ' . $h->progress_actions . ' in the curriculum' }}">@include('portal.i', ['i' => ['free' => 'pause', 'met' => 'check', 'miss' => 'x'][$is]])</li>@endforeach</ul>
                    <p class="muted small-t">{{ $history->where('met', true)->count() }} of the last {{ $history->count() }} weeks met.</p>
                </section>
            @endif
            <section class="box box__in">
                <h2 class="h2">If you miss a week</h2>
                <ol class="numbered">
                    <li>{{ $settings['fee_from'] > 1 ? 'The first time is a warning.' : 'Each miss costs a penalty.' }}</li>
                    @if($settings['fee'] > 0)<li>{{ $settings['fee_from'] === 2 ? 'The second week in a row' : "Week {$settings['fee_from']} in a row" }} costs {{ $fee }}, and your progress is on hold until it is paid.</li>@endif
                    <li>After that the team looks at your place in the program.</li>
                </ol>
                <p class="muted small-t" style="margin-top:12px">One good week and the count starts again from zero. Your first week never counts. If something serious happened, <a class="text-link" href="{{ route('help.index') }}">tell the team</a>: they can excuse a week.</p>
            </section>
        </aside>
    </div>
</div>
@endsection
