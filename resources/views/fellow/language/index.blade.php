@extends('layouts.app')
@section('title', 'Speak like a pro')
@section('content')
@include('fellow.language._styles')
@php
    $g = $growth;
    $labels = $content['rating_labels'] ?? [];
    $maxWeek = max(1, collect($g['weeks'])->max('owned'));
    $nextChapter = collect($g['chapters'])->first(fn ($c) => $c['reached'] && !$c['unlocked']);
@endphp
<div class="max-w-5xl mx-auto space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="sp-label">{{ $track->name }}</p>
            <h1 class="text-2xl font-bold text-white">🎙️ {{ $content['title'] ?? 'Speak like a pro' }}</h1>
            <p class="text-dark-400 mt-1" style="max-width: 46rem;">{{ $content['intro'] ?? '' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('language.guide') }}" class="sp-btn-ghost">📖 How professionals talk</a>
            <a href="{{ route('language.words') }}" class="sp-btn-ghost">📚 Word bank</a>
        </div>
    </div>

    {{-- The four numbers that show real growth --}}
    <div class="sp-grid">
        <div class="sp-card sp-card-accent">
            <p class="sp-label">Words you own</p>
            <p class="sp-kpi mt-1">{{ $g['owned'] }} <small>of {{ $g['total'] }}</small></p>
            <div class="sp-bar mt-2"><span style="width: {{ $g['total'] ? round(100 * $g['owned'] / $g['total']) : 0 }}%"></span></div>
            <p class="sp-muted mt-2">{{ $g['owned_this_week'] ? '+' . $g['owned_this_week'] . ' this week. ' : '' }}{{ $g['learning'] }} more on the way.</p>
        </div>
        <div class="sp-card">
            <p class="sp-label">Real job adverts</p>
            <p class="sp-kpi mt-1">{{ $g['advert_percent'] }}%</p>
            <div class="sp-bar sp-bar-amber mt-2"><span style="width: {{ $g['advert_percent'] }}%"></span></div>
            <p class="sp-muted mt-2">of the professional words that {{ $advertsTotal ?: 'real' }} entry-level data job adverts use, weighted by how often they use them. You own {{ $g['advert_owned'] }} of {{ $g['advert_words'] }}.</p>
        </div>
        <div class="sp-card">
            <p class="sp-label">Workplace skills unlocked</p>
            <p class="sp-kpi mt-1">{{ $g['unlocked'] }} <small>of {{ count($g['chapters']) }}</small></p>
            <p class="sp-muted mt-2">A skill unlocks when you pass the chapter's key-word check, speak its workplace moment, and own {{ $settings['own_percent'] }}% of its words.</p>
        </div>
        <div class="sp-card">
            <p class="sp-label">Times you've spoken</p>
            <p class="sp-kpi mt-1">{{ $g['speeches'] }}</p>
            <p class="sp-muted mt-2">Every spoken moment is rated on the same six-part standard, so you can see yourself improve.</p>
        </div>
    </div>

    {{-- Today --}}
    <div class="sp-card sp-card-accent flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-white font-semibold text-lg">
                @if($dailyLeft > 0) 🔤 Today's words: {{ $dailyLeft }} to go @else ✅ Today's words are done @endif
            </p>
            <p class="sp-muted mt-1">A few words a day, every day. Each time a word comes back, the question goes deeper: what it means, then how to use it, then when to choose it, then how a professional says it.</p>
        </div>
        @if($dailyLeft > 0)
            <a href="{{ route('language.practice') }}" class="btn btn-primary">Practise now</a>
        @elseif($nextChapter)
            <a href="{{ route('language.moment', $nextChapter['chapter']) }}" class="btn btn-secondary">Practise speaking</a>
        @endif
    </div>

    {{-- Chapters: the ladder of workplace skills --}}
    <div class="sp-card">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-white font-semibold text-lg">Your ladder of workplace skills</h2>
            <p class="sp-muted">Before each chapter project: pass the key-word check ({{ $settings['pass_percent'] }}%) and speak the moment once.</p>
        </div>
        @foreach($g['chapters'] as $c)
            <div class="sp-row" style="{{ $c['reached'] ? '' : 'opacity: .55;' }}">
                <div>
                    <p class="sp-label">Chapter {{ $c['chapter'] }}</p>
                    <p class="text-white font-medium">{{ $c['unlocked'] ? '🏅' : ($c['reached'] ? '🎯' : '🔒') }} {{ $c['capability'] ?? 'Chapter ' . $c['chapter'] }}</p>
                    @if($c['unlocked'])<span class="sp-pill sp-pill-ok mt-1">Unlocked</span>@endif
                </div>
                <div>
                    <p class="sp-muted">Words: <b class="text-white">{{ $c['owned'] }}</b> of {{ $c['words'] }} owned</p>
                    <div class="sp-bar mt-1"><span style="width: {{ $c['own_percent'] }}%"></span></div>
                </div>
                <div>
                    @if(!$c['reached'])
                        <span class="sp-pill sp-pill-lock">🔒 Key-word check</span>
                    @elseif($c['check_passed'])
                        <span class="sp-pill sp-pill-ok">✓ Check {{ $c['best_percent'] }}%</span>
                        <a href="{{ route('language.check', $c['chapter']) }}" class="sp-muted" style="margin-left: 6px;">retake</a>
                    @else
                        <a href="{{ route('language.check', $c['chapter']) }}" class="sp-btn-sm">Take the check{{ $c['best_percent'] !== null ? ' (best ' . $c['best_percent'] . '%)' : '' }}</a>
                    @endif
                </div>
                <div>
                    @if(!$c['moment'])
                        <span class="sp-muted">No spoken moment</span>
                    @elseif(!$c['reached'])
                        <span class="sp-pill sp-pill-lock">🔒 {{ $c['moment']['title'] }}</span>
                    @elseif($c['spoken'])
                        <a href="{{ route('language.moment', $c['chapter']) }}" class="sp-pill sp-pill-ok">✓ {{ $c['moment']['title'] }}: {{ $labels[(string) max(1, (int) round($c['best_speech']))] ?? '' }}</a>
                    @else
                        <a href="{{ route('language.moment', $c['chapter']) }}" class="sp-btn-sm">🎙️ {{ $c['moment']['title'] }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
        {{-- Words owned over time --}}
        <div class="sp-card">
            <h2 class="text-white font-semibold">Words you own, week by week</h2>
            <p class="sp-muted mt-1">A word counts as yours when you get it right on two different days, or get it right and use it well when you speak.</p>
            <div class="sp-chart mt-4">
                @foreach($g['weeks'] as $w)
                    <div><i>{{ $w['owned'] }}</i><b style="height: {{ max(2, round(90 * $w['owned'] / $maxWeek)) }}%"></b><span>{{ $w['label'] }}</span></div>
                @endforeach
            </div>
        </div>

        {{-- Speaking: first vs latest --}}
        <div class="sp-card">
            <h2 class="text-white font-semibold">How you speak: first time vs now</h2>
            @if(!$g['first_speech'])
                <p class="sp-muted mt-2">Speak your first workplace moment to see your starting point. Everyone starts somewhere; what matters is the line going up.</p>
            @else
                <p class="sp-muted mt-1">Grey: your first moment. Colour: {{ $g['latest_speech'] ? 'your latest' : 'speak again to compare' }}. Each part is rated 1 to 4.</p>
                <div class="sp-dims mt-3">
                    @foreach($g['speaking'] as $d)
                        @php $now = $d['latest'] ?? $d['first']; @endphp
                        <div class="sp-dim">
                            <span>{{ $d['label'] }}</span>
                            <div class="sp-dots">@for($i = 1; $i <= 4; $i++)<span class="{{ $i <= $now ? 'on' : ($i <= $d['first'] ? 'first' : '') }}"></span>@endfor</div>
                            <span class="{{ $d['latest'] !== null && $d['latest'] > $d['first'] ? 'text-green-400' : 'text-dark-400' }}">{{ $d['latest'] !== null && $d['latest'] !== $d['first'] ? ($d['latest'] > $d['first'] ? '+' : '') . ($d['latest'] - $d['first']) : '' }}</span>
                        </div>
                    @endforeach
                </div>
                @if($g['latest_speech'])
                    <div class="flex flex-wrap gap-4 mt-4 sp-muted">
                        @if($g['first_speech']->wpm && $g['latest_speech']->wpm)<span>Pace: {{ $g['first_speech']->wpm }} → <b class="text-white">{{ $g['latest_speech']->wpm }}</b> words/min</span>@endif
                        @if($g['first_speech']->mode === 'voice' && $g['latest_speech']->mode === 'voice')<span>Filler words: {{ $g['first_speech']->fillers }} → <b class="text-white">{{ $g['latest_speech']->fillers }}</b></span>@endif
                    </div>
                    <details class="mt-3">
                        <summary class="text-primary-300 text-sm" style="cursor: pointer;">Read your first and latest side by side</summary>
                        <div class="grid gap-3 mt-3" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
                            <div><p class="sp-label">First · {{ $g['first_speech']->created_at->format('j M') }}</p><p class="sp-quote mt-1">{{ $g['first_speech']->transcript }}</p></div>
                            <div><p class="sp-label">Latest · {{ $g['latest_speech']->created_at->format('j M') }}</p><p class="sp-quote sp-quote-strong mt-1">{{ $g['latest_speech']->transcript }}</p></div>
                        </div>
                    </details>
                @endif
            @endif
        </div>
    </div>

    <div class="grid gap-5" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
        {{-- Words employers use most --}}
        <div class="sp-card">
            <h2 class="text-white font-semibold">The words employers use most</h2>
            <p class="sp-muted mt-1">From {{ $advertsTotal ?: 'real' }} real entry-level data job adverts (US, UK, remote and Africa). Green ones are already yours.</p>
            <div class="flex flex-wrap gap-2 mt-3">
                @foreach($g['top_advert_words'] as $w)
                    <span class="sp-chip {{ $w['owned'] ? 'owned' : '' }}">{{ $w['owned'] ? '✓' : '' }} {{ $w['term'] }} <span class="text-dark-500">· {{ $w['adverts'] }}</span></span>
                @endforeach
            </div>
        </div>

        {{-- Reviewers --}}
        <div class="sp-card">
            <h2 class="text-white font-semibold">What reviewers say about your communication</h2>
            @if($g['reviewed']['average'] === null)
                <p class="sp-muted mt-2">Every chapter project is scored on communication by a reviewer ({{ $g['reviewed']['total'] }} projects). Your scores will appear here: they are the proof employers trust most.</p>
            @else
                <p class="sp-kpi mt-1">{{ $g['reviewed']['average'] }}<small>/100 average</small></p>
                <ul class="sp-list mt-2">
                    @foreach($g['reviewed']['scores'] as $s)<li>{{ $s['title'] }}: <b class="text-white">{{ $s['score'] }}</b></li>@endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
@endsection
