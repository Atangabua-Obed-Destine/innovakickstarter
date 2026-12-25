@extends('layouts.app')

@section('title', 'Follow-up')

@section('content')
@php
    $tabs = ['follow-ups' => '⏰ Follow-ups (' . $followUps->count() . ')', 'messages' => '💬 Messages', 'sanctions' => '⚖️ Sanctions (' . $sanctionsInForce->count() . ' in force)'];
    $dueToday = $followUps->filter(fn ($n) => $n->follow_up_on->lte(today()));
    $later = $followUps->filter(fn ($n) => $n->follow_up_on->gt(today()));
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Follow-up</h1>
        <p class="text-dark-400">Follow-ups you planned in fellows' notes, pop-up messages with read receipts, and sanctions. To add a note or a sanction, open the fellow from <a href="{{ route('admin.fellows.index') }}" class="text-primary-400">Fellows</a>.</p>
    </div>

    <div class="flex flex-wrap gap-1 border-b border-dark-700">
        @foreach($tabs as $key => $label)
            <a href="{{ route('admin.follow-up.index', ['tab' => $key]) }}" class="px-3 py-2 text-sm rounded-t-lg {{ $tab === $key ? 'bg-dark-800 text-white border border-b-0 border-dark-700' : 'text-dark-400 hover:text-white' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if($tab === 'follow-ups')
        <div class="flex items-center gap-3 text-sm">
            <a href="{{ route('admin.follow-up.index', ['tab' => 'follow-ups']) }}" class="{{ !$mine ? 'text-white font-semibold' : 'text-dark-400' }}">Everyone's</a>
            <a href="{{ route('admin.follow-up.index', ['tab' => 'follow-ups', 'mine' => 1]) }}" class="{{ $mine ? 'text-white font-semibold' : 'text-dark-400' }}">Only mine</a>
        </div>
        @foreach(['Due now' => $dueToday, 'Coming up' => $later] as $heading => $list)
            <div class="card p-5">
                <h3 class="text-white font-semibold mb-3">{{ $heading }} <span class="text-dark-500 font-normal">({{ $list->count() }})</span></h3>
                @forelse($list as $n)
                    <div class="py-3 border-b border-dark-700/60 last:border-0 text-sm" x-data="{ closing: false }">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <a href="{{ route('admin.fellows.show', $n->fellow_id) }}" class="text-white font-medium hover:text-primary-400">{{ $n->fellow?->name }}</a>
                            <span class="text-xs {{ $n->isOverdue() ? 'text-red-400' : ($n->follow_up_on->isToday() ? 'text-amber-400' : 'text-dark-400') }}">{{ $n->follow_up_on->isToday() ? 'Today' : $n->follow_up_on->format('D j M') }}{{ $n->isOverdue() ? ' · overdue ' . $n->follow_up_on->diffForHumans(null, true) : '' }}</span>
                        </div>
                        <p class="text-dark-300 mt-1 whitespace-pre-line">{{ $n->body }}</p>
                        <p class="text-dark-500 text-xs mt-1">Note by {{ $n->author?->name ?? 'team' }}, {{ $n->created_at->format('j M') }} · <button type="button" class="text-primary-400" @click="closing = !closing">Mark done</button></p>
                        <form x-show="closing" x-cloak method="POST" action="{{ route('admin.notes.done', $n) }}" class="mt-2 flex flex-col sm:flex-row gap-2">
                            @csrf
                            <input name="outcome" class="form-input text-sm flex-1" placeholder="What happened? (optional, saved on their file)">
                            <button class="btn btn-secondary text-xs">Done</button>
                        </form>
                    </div>
                @empty
                    <p class="text-dark-400 text-sm">Nothing here.</p>
                @endforelse
            </div>
        @endforeach
        @if($recentlyDone->isNotEmpty())
            <div class="card p-5">
                <h3 class="text-white font-semibold mb-3">Done in the last 2 weeks</h3>
                @foreach($recentlyDone as $n)
                    <p class="text-sm py-1 text-dark-400"><a href="{{ route('admin.fellows.show', $n->fellow_id) }}" class="text-dark-200 hover:text-primary-400">{{ $n->fellow?->name }}</a> · {{ Str::limit($n->body, 90) }} · <span class="text-green-400">done {{ $n->follow_up_done_at->format('j M') }}{{ $n->doneBy ? ' by ' . $n->doneBy->name : '' }}</span></p>
                @endforeach
            </div>
        @endif
    @endif

    @if($tab === 'messages')
        <form id="compose" method="POST" action="{{ route('admin.follow-up.send') }}" class="card p-5 space-y-3" x-data="{ audience: '{{ old('audience', 'track') }}' }">
            @csrf
            <h3 class="text-white font-semibold">New pop-up message</h3>
            <p class="text-dark-400 text-sm">It opens in a window on each fellow's next page and stays until they press "I've read this". It also goes to their bell. You'll see who has read it.</p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="form-label">Send to</label>
                    <select name="audience" x-model="audience" class="form-input">
                        <option value="track">Everyone on a track</option>
                        <option value="cohort">A cohort</option>
                        <option value="all">All active fellows</option>
                    </select>
                </div>
                <div x-show="audience === 'track'">
                    <label class="form-label">Track</label>
                    <select name="audience_id" class="form-input" :disabled="audience !== 'track'">
                        @foreach($tracks as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select>
                </div>
                <div x-show="audience === 'cohort'" x-cloak>
                    <label class="form-label">Cohort</label>
                    <select name="audience_id" class="form-input" :disabled="audience !== 'cohort'">
                        @foreach($cohorts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Type</label>
                    <select name="kind" class="form-input">
                        <option value="message">Message</option>
                        <option value="warning">Important notice (shown in amber)</option>
                    </select>
                </div>
            </div>
            <div><label class="form-label">Title</label><input name="title" value="{{ old('title') }}" required maxlength="160" class="form-input"></div>
            <div><label class="form-label">Message</label><textarea name="body" required minlength="10" rows="5" class="form-input">{{ old('body') }}</textarea></div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div><label class="form-label">Link (optional)</label><input name="action_url" type="url" value="{{ old('action_url') }}" class="form-input" placeholder="{{ route('curriculum.index') }}"></div>
                <div><label class="form-label">Button text</label><input name="action_label" value="{{ old('action_label') }}" maxlength="60" class="form-input" placeholder="Open"></div>
            </div>
            <div class="flex justify-end"><button class="btn btn-primary" onclick="return confirm('Send this pop-up now?')">Send</button></div>
        </form>

        <div class="card p-5">
            <h3 class="text-white font-semibold mb-3">Sent messages</h3>
            @forelse($messages as $m)
                @php $pct = $m->recipients_count ? round($m->acknowledged_count / $m->recipients_count * 100) : 0; @endphp
                <a href="{{ route('admin.follow-up.message', $m) }}" class="flex flex-wrap items-center justify-between gap-3 py-3 border-b border-dark-700/60 last:border-0 hover:bg-dark-800/40 -mx-2 px-2 rounded">
                    <div class="min-w-0">
                        <p class="text-white text-sm">{{ $m->kind === 'warning' ? '⚠️ ' : '' }}{{ $m->title }}</p>
                        <p class="text-dark-500 text-xs">{{ $m->created_at->format('j M Y, H:i') }} · {{ $m->audience_label }} · by {{ $m->sender?->name ?? 'team' }}</p>
                    </div>
                    <div class="w-40">
                        <p class="text-xs text-dark-300 text-right">{{ $m->acknowledged_count }}/{{ $m->recipients_count }} read</p>
                        <div class="h-1.5 bg-dark-700 rounded-full mt-1 overflow-hidden"><div class="h-full {{ $pct >= 80 ? 'bg-green-500' : 'bg-amber-500' }}" style="width: {{ $pct }}%"></div></div>
                    </div>
                </a>
            @empty
                <p class="text-dark-400 text-sm">No messages sent yet.</p>
            @endforelse
            <div class="mt-3">{{ $messages->links() }}</div>
        </div>
    @endif

    @if($tab === 'sanctions')
        <div class="card p-5">
            <h3 class="text-white font-semibold mb-3">In force now</h3>
            @forelse($sanctionsInForce as $s)
                <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-b border-dark-700/60 last:border-0 text-sm">
                    <div><a href="{{ route('admin.fellows.show', $s->fellow_id) }}#messages" class="text-white hover:text-primary-400">{{ $s->fellow?->name }}</a> · {{ $s->meta()['icon'] }} {{ $s->meta()['label'] }}<p class="text-dark-400 text-xs">{{ Str::limit($s->reason, 140) }}</p></div>
                    <span class="text-dark-500 text-xs">{{ $s->created_at->format('j M') }} by {{ $s->issuer?->name ?? 'team' }}{{ $s->ends_at ? ' · until ' . $s->ends_at->format('j M') : ' · until lifted' }}</span>
                </div>
            @empty
                <p class="text-dark-400 text-sm">No holds, suspensions or removals in force.</p>
            @endforelse
        </div>
        <div class="card p-5">
            <h3 class="text-white font-semibold mb-3">Latest decisions</h3>
            @forelse($recentSanctions as $s)
                <p class="text-sm py-1.5 border-b border-dark-700/40 last:border-0 text-dark-400">
                    {{ $s->created_at->format('j M') }} · <a href="{{ route('admin.fellows.show', $s->fellow_id) }}#messages" class="text-dark-200 hover:text-primary-400">{{ $s->fellow?->name }}</a> · {{ $s->meta()['icon'] }} {{ $s->meta()['label'] }} by {{ $s->issuer?->name ?? 'team' }}
                    @if($s->lifted_at)<span class="text-green-400"> · lifted {{ $s->lifted_at->format('j M') }}{{ $s->lifter ? ' by ' . $s->lifter->name : '' }}</span>@endif
                </p>
            @empty
                <p class="text-dark-400 text-sm">No sanctions yet.</p>
            @endforelse
        </div>
    @endif
</div>
@endsection
