@extends('layouts.app')
@section('title', 'App testing · ' . $programme->name)
@section('content')
@php $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500'; @endphp
<div class="space-y-5">
    @include('readiness._header', ['tab' => 'testing'])

    <div class="card p-5">
        <h2 class="text-white font-semibold">How the closed test works</h2>
        <ul class="text-dark-300 text-sm mt-2 space-y-1" style="list-style: disc; margin-left: 1.2rem;">
            <li>Join with your <b>Google (Gmail) account</b>, open the Play test link, accept, then install the app <b>from the Play Store</b> (not an APK).</li>
            <li>Keep the app installed and do <b>one task a day for {{ $apps->max('required_days') ?: 14 }} days</b>. Google only counts testers who stay in every day.</li>
            <li>Use your <b>training account</b> only (e.g. "TEST Fellow 07"). Never use a real customer's or driver's account.</li>
            <li>Mobile Money: each test payment between <b>{{ number_format($limits['min']) }} and {{ number_format($limits['max']) }} FCFA</b>, at most <b>{{ number_format($limits['max_per_tester']) }} FCFA</b> in total. Log every payment below; it is refunded by hand at the end. The 3% Mobile Money fee is not refunded.</li>
        </ul>
    </div>

    @foreach($apps as $app)
        @php $t = $testers->get($app->id); $row = $plan->firstWhere(fn ($r) => $r['app']->id === $app->id); @endphp
        <div class="card p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-white font-semibold text-lg">{{ $app->name }}</h2>
                    <p class="text-dark-400 text-xs">{{ $app->package }} · {{ $app->required_testers }}+ testers · {{ $app->required_days }} days in a row</p>
                </div>
                @if($app->play_test_url && $member?->is_tester)<a href="{{ $app->play_test_url }}" target="_blank" rel="noopener" class="btn btn-secondary text-sm">Open Play test link ↗</a>@endif
            </div>

            @if($member?->is_tester)
                @if(!$t || $t->left_on || !$t->opted_in_on)
                    <form method="POST" action="{{ route('readiness.testing.join', [$programme, $app]) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="text-dark-300 text-sm flex-1" style="min-width: 240px">The Google account you use on your phone
                            <input type="email" name="play_email" value="{{ old('play_email', $member->play_email) }}" class="{{ $input }} mt-1" required placeholder="yourname@gmail.com">
                        </label>
                        <button class="btn btn-primary text-sm">I joined and installed it</button>
                    </form>
                    @if($t?->left_on)<p class="text-amber-300 text-xs">You left on {{ $t->left_on->format('j M') }}. Joining again restarts your {{ $app->required_days }}-day count.</p>@endif
                @else
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-lg bg-dark-800">
                        <p class="text-sm text-dark-300">Day <b class="text-white">{{ min($t->daysIn(), $app->required_days) }}</b> of {{ $app->required_days }} · in since {{ $t->opted_in_on->format('D j M') }}
                            · {!! $t->confirmed_at ? '<span class="text-green-400">✅ on the Play tester list</span>' : '<span class="text-amber-300">⏳ waiting for the team to see you on the Play tester list</span>' !!}</p>
                        <form method="POST" action="{{ route('readiness.testing.leave', [$programme, $app]) }}" onsubmit="return confirm('Leave the test? Your day count will stop and restart if you join again.')">@csrf<button class="text-dark-500 hover:text-red-300 text-xs">Leave test</button></form>
                    </div>
                    @if($row)
                        @forelse($row['today'] as $task)
                            @include('readiness._task', ['task' => $task, 'done' => in_array($task->id, $row['done_ids'], true)])
                        @empty
                            <p class="text-dark-400 text-sm">No task set for today. Use the app normally and report anything odd.</p>
                        @endforelse
                        @if($row['missed']->isNotEmpty())
                            <details class="mt-2">
                                <summary class="text-amber-300 text-sm cursor-pointer">{{ $row['missed']->count() }} earlier {{ Str::plural('task', $row['missed']->count()) }} not done — catch up</summary>
                                <div class="mt-3 space-y-3">@foreach($row['missed'] as $task)@include('readiness._task', ['task' => $task, 'done' => false])@endforeach</div>
                            </details>
                        @endif
                    @endif
                @endif
            @elseif(!$isLead)
                <p class="text-dark-400 text-sm">You're not listed as a tester. Ask the test lead if you should be.</p>
            @endif

            @if($isLead && ($s = $status->get($app->id)))
                <div class="border-t border-dark-700 pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-white text-sm font-medium">Testers: {{ $s['complete'] }} complete · {{ $s['opted_in'] }} opted in · {{ $s['confirmed'] }} confirmed
                            @if($s['met'])<span class="badge badge-success">Play requirement met</span>@elseif($s['earliest'])<span class="text-dark-400"> · earliest finish {{ $s['earliest']->format('D j M') }}</span>@endif
                        </p>
                        <p class="text-dark-500 text-xs">Aim for 16–20 testers so the count stays above {{ $app->required_testers }} if someone leaves.</p>
                    </div>
                    <div class="overflow-x-auto mt-2">
                        <table class="w-full text-sm">
                            <thead><tr class="text-dark-400 text-left"><th class="py-1 pr-4">Tester</th><th class="pr-4">Google account</th><th class="pr-4">Days</th><th class="pr-4">Tasks</th><th class="pr-4">Last activity</th><th>Play list</th></tr></thead>
                            <tbody>
                            @foreach($s['rows'] as $r)
                                <tr class="border-t border-dark-700">
                                    <td class="py-2 pr-4 text-white">{{ $r['tester']->member->user->name }}</td>
                                    <td class="pr-4 text-dark-300">{{ $r['tester']->member->play_email ?: '—' }}</td>
                                    <td class="pr-4 {{ $r['days'] >= $app->required_days ? 'text-green-400' : 'text-dark-200' }}">{{ $r['tester']->left_on ? 'left ' . $r['tester']->left_on->format('j M') : $r['days'] }}</td>
                                    <td class="pr-4 text-dark-200">{{ $r['runs'] }}</td>
                                    <td class="pr-4 {{ $r['quiet'] ? 'text-amber-300' : 'text-dark-300' }}">{{ $r['last']?->format('D j M') ?? 'none' }}{{ $r['quiet'] ? ' · quiet' : '' }}</td>
                                    <td>
                                        @if(auth()->user()->role === \App\Enums\UserRole::ADMIN)
                                            <form method="POST" action="{{ route('admin.readiness.testers.confirm', [$programme, $r['tester']]) }}">@csrf
                                                <button class="text-xs {{ $r['tester']->confirmed_at ? 'text-green-400' : 'text-primary-400' }}">{{ $r['tester']->confirmed_at ? '✅ confirmed' : 'Confirm' }}</button>
                                            </form>
                                        @else
                                            <span class="text-xs {{ $r['tester']->confirmed_at ? 'text-green-400' : 'text-dark-500' }}">{{ $r['tester']->confirmed_at ? '✅' : '—' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endforeach

    @foreach($suites as $s)
        <div class="card p-5 space-y-3" id="suite-{{ $s['suite']->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-white font-semibold text-lg">🧪 {{ $s['suite']->name }}</h2>
                    <p class="text-dark-400 text-xs">End-to-end test cases on the training accounts · {{ $s['passed'] }} of {{ $s['total'] }} passed{{ $s['failed'] ? ' · ' . $s['failed'] . ' failing' : '' }}</p>
                </div>
            </div>
            @foreach($s['rows'] as $r)
                @php $case = $r['case']; $last = $r['last']; @endphp
                <div x-data="{ open: false }" class="rounded-lg bg-dark-800">
                    <button type="button" class="w-full text-left p-3 flex flex-wrap items-center justify-between gap-2" @click="open = !open">
                        <span class="text-sm text-white">@unless(Str::startsWith(Str::upper($case->title), Str::upper($case->key)))<span class="text-dark-400">{{ strtoupper($case->key) }}</span> @endunless{{ $case->title }}</span>
                        <span class="text-xs {{ $last?->result === 'pass' ? 'text-green-400' : ($last ? 'text-red-300' : 'text-dark-500') }}">
                            {{ $last ? (\App\Models\Readiness\TestRun::RESULTS[$last->result] ?? $last->result) . ' · ' . $last->member->user->name . ' · ' . $last->ran_on->format('j M') : 'Not run yet' }}
                            @if($case->severity) · if it fails: {{ strtoupper($case->severity) }}@endif
                        </span>
                    </button>
                    <div x-show="open" x-cloak class="px-3 pb-3">
                        @if($canRunSuites)
                            @include('readiness._task', ['task' => $case, 'done' => false])
                        @else
                            @if($case->steps)<div class="lesson-md readiness-md text-sm">{!! Str::markdown($case->steps, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>@endif
                            @if($case->expected)<p class="text-sm mt-2"><span class="text-primary-300">Expected:</span> <span class="text-dark-300">{{ $case->expected }}</span></p>@endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    @if($member?->is_tester)
        <div class="card p-5" id="payments">
            <h2 class="text-white font-semibold">💳 My test payments</h2>
            <p class="text-dark-400 text-sm mt-1">Log every Mobile Money payment you make during the test. You'll find the Fapshi reference on the receipt.</p>
            <form method="POST" action="{{ route('readiness.payments.store', $programme) }}" class="grid gap-2 sm:grid-cols-3 mt-3">
                @csrf
                <select name="app_id" class="{{ $input }}"><option value="">App…</option>@foreach($apps as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                <input name="trip_ref" class="{{ $input }}" required maxlength="80" placeholder="Trip or order number">
                <input name="provider_ref" class="{{ $input }}" required maxlength="120" placeholder="Fapshi reference">
                <input name="amount" type="number" min="{{ $limits['min'] }}" max="{{ $limits['max'] }}" class="{{ $input }}" required placeholder="Amount (FCFA, without the fee)">
                <input name="fee" type="number" min="0" class="{{ $input }}" placeholder="Mobile Money fee (FCFA)">
                <input name="payer_phone" class="{{ $input }}" required maxlength="30" placeholder="Phone that paid (for the refund)">
                <input name="paid_on" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="{{ $input }}" required>
                <input name="note" class="{{ $input }} sm:col-span-2" maxlength="1000" placeholder="Note (optional)">
                <div><button class="btn btn-primary text-sm">Log payment</button></div>
            </form>
            @if($payments->isNotEmpty())
                <div class="overflow-x-auto mt-4">
                    <table class="w-full text-sm">
                        <thead><tr class="text-dark-400 text-left"><th class="py-1 pr-4">Date</th><th class="pr-4">App</th><th class="pr-4">Trip/order</th><th class="pr-4">Fapshi ref</th><th class="pr-4">Amount</th><th>Refund</th></tr></thead>
                        <tbody>
                        @foreach($payments as $p)
                            <tr class="border-t border-dark-700 text-dark-200">
                                <td class="py-2 pr-4">{{ $p->paid_on->format('j M') }}</td><td class="pr-4">{{ $p->app?->name ?? '—' }}</td><td class="pr-4">{{ $p->trip_ref }}</td><td class="pr-4">{{ $p->provider_ref }}</td>
                                <td class="pr-4">{{ number_format($p->amount) }}</td>
                                <td class="{{ $p->refund_status === 'refunded' ? 'text-green-400' : 'text-amber-300' }}">{{ ['pending' => 'Pending', 'refunded' => 'Refunded', 'not_needed' => 'Not needed'][$p->refund_status] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <p class="text-dark-400 text-xs mt-2">Total {{ number_format($payments->sum('amount')) }} of {{ number_format($limits['max_per_tester']) }} FCFA allowed.</p>
                </div>
            @endif
        </div>
    @endif
</div>
@include('readiness._md-style')
@endsection
