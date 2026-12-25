@extends('layouts.app')

@section('title', 'Fellow: ' . $fellow->name)

@section('content')
@php
    $flagStyle = [
        'red' => 'border-red-500/40 bg-red-500/10 text-red-300',
        'orange' => 'border-orange-500/40 bg-orange-500/10 text-orange-300',
        'amber' => 'border-amber-500/40 bg-amber-500/10 text-amber-300',
        'blue' => 'border-blue-500/40 bg-blue-500/10 text-blue-300',
    ];
    $chapters = collect($o['chapters']);
    $current = $chapters->firstWhere('state', 'current');
    $required = $chapters->whereIn('role', [null, 'core', 'major']);
    $doneTotal = $required->sum('done');
    $reqTotal = $required->sum('total');
    $lastWeek = $o['weeks']->first();
    $statusBadge = fn ($s) => match ($s?->value ?? $s) {
        'completed', 'approved', 'paid', 'present', 'met' => 'badge-success',
        'submitted', 'peer_review', 'under_review', 'pending', 'in_progress', 'scheduled', 'partially_paid', 'late' => 'badge-primary',
        'rejected', 'overdue', 'absent', 'no_show', 'cancelled', 'changes_requested', 'needs_revision' => 'badge-danger',
        default => 'badge-warning',
    };
    $tabs = ['learning' => '📚 Learning', 'practice' => '🏋️ Practice', 'weeks' => '📏 Weekly bar & attendance', 'interviews' => '🎤 Interviews & projects', 'money' => '💰 Fees', 'messages' => '💬 Messages & sanctions', 'history' => '🕓 Score history'];
@endphp

<div class="space-y-6" x-data="{ tab: (location.hash || '#learning').slice(1), modal: null, level: 'warning' }" x-init="$watch('tab', t => history.replaceState(null, '', '#' + t))">

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
        <div>
            <nav class="text-sm text-dark-400 mb-2">
                <a href="{{ route('admin.fellows.index') }}" class="hover:text-white">Fellows</a> <span class="mx-1">›</span> <span class="text-dark-300">{{ $fellow->name }}</span>
            </nav>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-white">{{ $fellow->name }}</h1>
                @if(!$fellow->is_active)
                    <span class="badge badge-danger">Switched off</span>
                @elseif($fellow->suspended_at)
                    <span class="badge badge-danger">Suspended</span>
                @else
                    <span class="badge badge-success">Active</span>
                @endif
            </div>
            <p class="text-dark-400 text-sm mt-1">
                {{ $fellow->email }}@if($fellow->phone) · <a href="tel:{{ $fellow->phone }}" class="hover:text-white">{{ $fellow->phone }}</a> · <a href="{{ \App\Support\WhatsApp::link($fellow->phone) ?? 'tel:' . $fellow->phone }}" target="_blank" rel="noopener" class="text-green-400 hover:text-green-300">WhatsApp</a>@endif
            </p>
            @if(\App\Services\WhatsApp\Notices::offered() && ($wa = \App\Models\WhatsAppContact::where('user_id', $fellow->id)->agreed()->first()))
                <form method="POST" action="{{ route('admin.whatsapp.stop', $wa) }}" class="text-dark-400 text-sm mt-1" onsubmit="return confirm('Stop the notices? Only the fellow can switch them on again.')">@csrf<input type="hidden" name="from" value="fellow">{{ $wa->problem ? 'Said yes to notices on WhatsApp, but the number cannot be reached.' : 'Gets our notices on WhatsApp.' }} <button class="underline hover:text-white">Stop them</button></form>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" @click="modal = 'message'">💬 Message</button>
            <button type="button" class="btn btn-secondary" @click="modal = 'note'">📝 Note / follow-up</button>
            <button type="button" class="btn btn-secondary" @click="modal = 'sanction'">⚖️ Sanction</button>
            <form action="{{ route('admin.fellows.impersonate', $fellow) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-ghost" title="See the platform exactly as this fellow sees it">👁️ Sign in as</button>
            </form>
            <form action="{{ route('admin.fellows.password-link', $fellow) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-ghost" title="For a fellow who forgot their password: makes a private link you send to them">🔑 New password link</button>
            </form>
            @if($fellow->is_active)
                <button type="button" class="btn btn-ghost text-red-400" @click="modal = 'off'">Switch off</button>
            @else
                <form action="{{ route('admin.fellows.toggle-status', $fellow) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-ghost text-green-400">Switch back on</button>
                </form>
            @endif
        </div>
    </div>

    @if(session('password_link'))
        @php $waText = "Hello {$fellow->name}, here is your private link to choose a new IKS password. It works once, for 24 hours. Don't share it:\n" . session('password_link'); @endphp
        <div class="card p-5 border border-primary-500/40" x-data="{ copied: false }">
            <h2 class="text-white font-semibold">Send this link to {{ $fellow->name }}</h2>
            <p class="text-dark-300 text-sm mt-1">They open it and choose a new password themselves. It works once, for 24 hours, and replaces any link made before. Make sure you are really talking to {{ $fellow->name }}: whoever has the link can enter the account.</p>
            <input type="text" readonly value="{{ session('password_link') }}" class="form-input w-full mt-3 text-sm" x-ref="link" @focus="$el.select()" aria-label="Private link">
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm" @click="$refs.link.select(); navigator.clipboard?.writeText($refs.link.value).then(() => copied = true)" x-text="copied ? 'Copied' : 'Copy the link'">Copy the link</button>
                @if($wa = \App\Support\WhatsApp::link($fellow->phone, $waText))<a class="btn btn-secondary btn-sm" target="_blank" rel="noopener noreferrer" href="{{ $wa }}">Send by WhatsApp</a>@endif
                <a class="btn btn-secondary btn-sm" href="mailto:{{ $fellow->email }}?subject={{ rawurlencode('Your new IKS password') }}&body={{ rawurlencode($waText) }}">Send by email</a>
            </div>
        </div>
    @endif

    {{-- What needs attention --}}
    @if($o['flags'])
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
            @foreach($o['flags'] as [$color, $title, $detail])
                <div class="rounded-lg border px-4 py-2 text-sm {{ $flagStyle[$color] ?? $flagStyle['blue'] }}">
                    <span class="font-semibold">{{ $title }}</span>@if($detail)<span class="text-dark-300"> · {{ $detail }}</span>@endif
                </div>
            @endforeach
        </div>
    @else
        <div class="rounded-lg border border-green-500/30 bg-green-500/10 px-4 py-2 text-sm text-green-300">Nothing needs attention right now.</div>
    @endif

    {{-- Summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="card p-4">
            <p class="text-dark-400 text-xs uppercase tracking-wider">Where they are</p>
            <p class="text-white font-semibold mt-1">{{ $current ? 'Chapter ' . $current['label'] : ($chapters->isEmpty() ? 'Not started' : 'All chapters done') }}</p>
            <p class="text-dark-400 text-xs mt-1 truncate" title="{{ $current['title'] ?? '' }}">{{ $current['title'] ?? ($o['track']?->name ?? 'No track') }}</p>
        </div>
        <div class="card p-4">
            <p class="text-dark-400 text-xs uppercase tracking-wider">Required lessons done</p>
            <p class="text-white font-semibold mt-1">{{ $doneTotal }} / {{ $reqTotal }}</p>
            <div class="h-2 bg-dark-700 rounded-full mt-2 overflow-hidden"><div class="h-full bg-primary-500" style="width: {{ $reqTotal ? round($doneTotal / $reqTotal * 100) : 0 }}%"></div></div>
        </div>
        <div class="card p-4">
            <p class="text-dark-400 text-xs uppercase tracking-wider">Last active</p>
            @php $quiet = $o['last_active'] ? (int) $o['last_active']->copy()->startOfDay()->diffInDays(today()) : null; @endphp
            <p class="font-semibold mt-1 {{ $quiet === null || $quiet >= 7 ? 'text-red-400' : ($quiet >= 3 ? 'text-amber-400' : 'text-green-400') }}">
                {{ $quiet === null ? 'No activity recorded' : ($quiet === 0 ? 'Today' : ($quiet === 1 ? 'Yesterday' : $quiet . ' days ago')) }}
            </p>
            <p class="text-dark-400 text-xs mt-1">Signed in {{ $fellow->last_login_at ? $fellow->last_login_at->diffForHumans() : 'never' }}</p>
        </div>
        <div class="card p-4">
            <p class="text-dark-400 text-xs uppercase tracking-wider">Weekly bar, last week</p>
            @if($lastWeek)
                <p class="font-semibold mt-1 {{ $lastWeek->met ? 'text-green-400' : 'text-red-400' }}">{{ $lastWeek->met ? 'Met' : ($lastWeek->exempt ? 'Excused' : 'Missed') }}</p>
                <p class="text-dark-400 text-xs mt-1">{{ !$lastWeek->met && $lastWeek->consecutive_misses ? $lastWeek->consecutive_misses . ' in a row' : 'Week of ' . $lastWeek->week_start->format('j M') }}</p>
            @else
                <p class="text-dark-300 font-semibold mt-1">Not evaluated yet</p>
            @endif
        </div>
    </div>

    {{-- Activity over the last 8 weeks --}}
    <div class="card p-4">
        <div class="flex items-center justify-between mb-3">
            <p class="text-dark-300 text-sm font-medium">Days active, last 8 weeks</p>
            <p class="text-dark-500 text-xs">{{ collect($o['days'])->where('count', '>', 0)->count() }} active {{ Str::plural('day', collect($o['days'])->where('count', '>', 0)->count()) }}</p>
        </div>
        <div class="flex flex-wrap gap-1">
            @foreach($o['days'] as $d)
                <div class="w-4 h-4 rounded-sm {{ $d['count'] === 0 ? 'bg-dark-700' : ($d['count'] < 5 ? 'bg-primary-800' : ($d['count'] < 15 ? 'bg-primary-600' : 'bg-primary-400')) }}"
                     title="{{ $d['date']->format('D j M') }}: {{ $d['count'] ? collect($d['kinds'])->map(fn ($n, $k) => str_replace('_', ' ', $k) . ' ' . $n)->implode(', ') : 'nothing' }}"></div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 space-y-4">
            {{-- Tabs --}}
            <div class="flex flex-wrap gap-1 border-b border-dark-700">
                @foreach($tabs as $key => $label)
                    <button type="button" @click="tab = '{{ $key }}'" class="px-3 py-2 text-sm rounded-t-lg"
                            :class="tab === '{{ $key }}' ? 'bg-dark-800 text-white border border-b-0 border-dark-700' : 'text-dark-400 hover:text-white'">{{ $label }}</button>
                @endforeach
            </div>

            {{-- Learning --}}
            <div x-show="tab === 'learning'" class="space-y-4">
                <div class="card p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                        <h3 class="text-white font-semibold">Chapters on their route</h3>
                        <p class="text-dark-400 text-sm">{{ $o['track']?->name ?? 'No track' }}@if($o['pathway']) · {{ $o['pathway'] }}@endif</p>
                    </div>
                    @forelse($o['chapters'] as $c)
                        <div class="py-2 border-b border-dark-700/60 last:border-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm {{ $c['state'] === 'current' ? 'text-white font-semibold' : 'text-dark-200' }}">
                                    {{ $c['label'] }}. {{ $c['title'] }}
                                    @if($c['role'] === 'minor')<span class="badge badge-primary ml-1">minor</span>@endif
                                    @if($c['state'] === 'current')<span class="badge badge-warning ml-1">current</span>@endif
                                </p>
                                <p class="text-xs text-dark-400">
                                    {{ $c['done'] }}/{{ $c['total'] }} done
                                    @if($c['waiting']) · <span class="text-purple-400">{{ $c['waiting'] }} waiting review</span>@endif
                                    @if($c['returned']) · <span class="text-red-400">{{ $c['returned'] }} sent back</span>@endif
                                    @if($c['last']) · {{ \Illuminate\Support\Carbon::parse($c['last'])->diffForHumans() }}@endif
                                </p>
                            </div>
                            <div class="h-1.5 bg-dark-700 rounded-full mt-1.5 overflow-hidden">
                                <div class="h-full {{ $c['state'] === 'done' ? 'bg-green-500' : 'bg-primary-500' }}" style="width: {{ $c['total'] ? round($c['done'] / $c['total'] * 100) : 0 }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-dark-400 text-sm">No curriculum on their track yet.</p>
                    @endforelse
                </div>

                <div class="card p-5">
                    <h3 class="text-white font-semibold mb-3">Latest lesson work</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-dark-400 text-left"><tr><th class="py-2 pr-3 font-medium">Lesson</th><th class="py-2 pr-3 font-medium">Status</th><th class="py-2 pr-3 font-medium">Updated</th><th class="py-2 font-medium"></th></tr></thead>
                            <tbody class="divide-y divide-dark-700/60">
                                @forelse($o['work'] as $p)
                                    <tr>
                                        <td class="py-2 pr-3 text-dark-200">{{ $p->curriculumActivity?->title ?? 'Lesson' }}<p class="text-dark-500 text-xs">{{ $p->curriculumActivity?->milestone?->title }}</p></td>
                                        <td class="py-2 pr-3"><span class="badge {{ $statusBadge($p->status) }}">{{ $p->status?->label() ?? $p->status }}</span>@if($p->score_awarded !== null)<span class="text-dark-400 text-xs ml-1">{{ $p->score_awarded }}%</span>@endif</td>
                                        <td class="py-2 pr-3 text-dark-400 text-xs">{{ $p->updated_at->diffForHumans() }}</td>
                                        <td class="py-2 text-right">@if($p->submitted_at)<a href="{{ route('admin.curriculum.reviews.show', $p) }}" class="text-primary-400 hover:text-primary-300 text-xs">{{ in_array($p->status?->value, ['submitted', 'peer_review', 'under_review'], true) ? 'Review →' : 'Open →' }}</a>@endif</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-4 text-dark-400">No lesson started yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Practice --}}
            <div x-show="tab === 'practice'" x-cloak class="space-y-4">
                @php $pr = $o['practice']; @endphp
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                    <div class="card p-4"><p class="text-dark-400 text-xs">⌨️ Typing best</p><p class="text-white font-semibold">{{ $pr['typing_best'] ? round($pr['typing_best']->wpm) . ' wpm · ' . round($pr['typing_best']->accuracy) . '%' : '—' }}</p><p class="text-dark-500 text-xs">{{ $pr['typing_sessions'] }} sessions{{ $pr['typing_last'] ? ', last ' . \Illuminate\Support\Carbon::parse($pr['typing_last'])->diffForHumans() : '' }}</p></div>
                    <div class="card p-4"><p class="text-dark-400 text-xs">🧪 Practice Lab</p><p class="text-white font-semibold">{{ $pr['practice_total'] }} answers</p><p class="text-dark-500 text-xs">{{ $pr['practice_total'] ? round($pr['practice_right'] / $pr['practice_total'] * 100) . '% right' : 'not used yet' }}{{ $pr['practice_last'] ? ', last ' . \Illuminate\Support\Carbon::parse($pr['practice_last'])->diffForHumans() : '' }}</p></div>
                    <div class="card p-4"><p class="text-dark-400 text-xs">🔁 Review cards, 30 days</p><p class="text-white font-semibold">{{ $pr['flash_30'] }} answers</p><p class="text-dark-500 text-xs">{{ $pr['flash_30'] ? round($pr['flash_right_30'] / $pr['flash_30'] * 100) . '% right' : '—' }}</p></div>
                    <div class="card p-4"><p class="text-dark-400 text-xs">🗣️ Speak like a pro</p><p class="text-white font-semibold">{{ count($pr['speak_checks_passed']) }} chapter {{ Str::plural('check', count($pr['speak_checks_passed'])) }} passed</p><p class="text-dark-500 text-xs">{{ $pr['speak_checks_failed'] }} failed attempts · {{ $pr['speeches'] }} spoken{{ $pr['speech_avg'] ? ', avg ' . number_format($pr['speech_avg'], 1) . '/5' : '' }}</p></div>
                    <div class="card p-4"><p class="text-dark-400 text-xs">🕵️ Data detective</p><p class="text-white font-semibold">{{ $pr['detective'] }} answers</p></div>
                    <div class="card p-4"><p class="text-dark-400 text-xs">🤖 AI mentor, 30 days</p><p class="text-white font-semibold">{{ $pr['mentor_30'] }} questions</p></div>
                </div>
                <div class="card p-5">
                    <h3 class="text-white font-semibold mb-3">Base Camp</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        @foreach($pr['base_camp'] as $area)
                            <div class="flex items-center justify-between rounded-lg bg-dark-800 px-3 py-2 text-sm">
                                <span class="text-dark-200">{{ $area['icon'] }} {{ $area['title'] }}</span>
                                <span class="{{ $area['ready'] ? 'text-green-400' : ($area['checked'] ? 'text-amber-400' : 'text-dark-500') }}">{{ $area['ready'] ? 'Ready ✓' : ($area['best'] ?? 'Not checked') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="card p-5">
                    <h3 class="text-white font-semibold mb-1">What they asked the AI mentor recently</h3>
                    <p class="text-dark-500 text-xs mb-3">Shows where they struggle. Their questions only, newest first.</p>
                    @forelse($pr['mentor_recent'] as $m)
                        <div class="py-2 border-b border-dark-700/60 last:border-0 text-sm"><span class="text-dark-500 text-xs">{{ $m->created_at->diffForHumans() }}</span><p class="text-dark-200">{{ Str::limit($m->content, 220) }}</p></div>
                    @empty
                        <p class="text-dark-400 text-sm">No questions yet.</p>
                    @endforelse
                </div>
            </div>

            {{-- Weekly bar & attendance --}}
            <div x-show="tab === 'weeks'" x-cloak class="space-y-4">
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">Weekly bar</h3><a href="{{ route('admin.support.index', ['tab' => 'standing']) }}" class="text-primary-400 text-xs">Excuse a week on Support →</a></div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="text-dark-400 text-left"><tr><th class="py-2 pr-3 font-medium">Week of</th><th class="py-2 pr-3 font-medium">Active days</th><th class="py-2 pr-3 font-medium">Practice days</th><th class="py-2 pr-3 font-medium">Progress</th><th class="py-2 pr-3 font-medium">Result</th><th class="py-2 font-medium">Penalty</th></tr></thead>
                            <tbody class="divide-y divide-dark-700/60">
                                @forelse($o['weeks'] as $w)
                                    <tr>
                                        <td class="py-2 pr-3 text-dark-200">{{ $w->week_start->format('j M') }}</td>
                                        <td class="py-2 pr-3 text-dark-300">{{ $w->active_days }}</td>
                                        <td class="py-2 pr-3 text-dark-300">{{ $w->practice_days }}</td>
                                        <td class="py-2 pr-3 text-dark-300">{{ $w->progress_actions }}</td>
                                        <td class="py-2 pr-3">@if($w->exempt)<span class="badge badge-primary" title="{{ $w->exempt_reason }}">Excused</span>@elseif($w->met)<span class="badge badge-success">Met</span>@else<span class="badge badge-danger">Missed{{ $w->consecutive_misses > 1 ? ' ×' . $w->consecutive_misses : '' }}</span>@endif</td>
                                        <td class="py-2 text-dark-300 text-xs">{{ $w->fee ? number_format($w->fee->amount_total) . ' ' . $w->fee->currency . ' (' . str_replace('_', ' ', $w->fee->status) . ')' : '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-4 text-dark-400">No week evaluated yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card p-5">
                    <h3 class="text-white font-semibold mb-3">Attendance</h3>
                    @if($o['attendance']['total'])
                        <div class="flex flex-wrap gap-2 mb-3">
                            @foreach($o['attendance']['counts'] as $st => $n)<span class="badge {{ $statusBadge($st) }}">{{ ucfirst(str_replace('_', ' ', $st)) }}: {{ $n }}</span>@endforeach
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @foreach($o['attendance']['recent'] as $r)
                                <span class="text-xs rounded px-2 py-1 bg-dark-800 {{ $r->status === 'present' ? 'text-green-400' : ($r->status === 'absent' ? 'text-red-400' : 'text-amber-400') }}">{{ $r->session?->date ? \Illuminate\Support\Carbon::parse($r->session->date)->format('j M') : '?' }} · {{ $r->status }}</span>
                            @endforeach
                        </div>
                    @else
                        <p class="text-dark-400 text-sm">No attendance sessions recorded.</p>
                    @endif
                </div>
            </div>

            {{-- Interviews & projects --}}
            <div x-show="tab === 'interviews'" x-cloak class="space-y-4">
                <div class="card p-5">
                    <h3 class="text-white font-semibold mb-3">Mock interviews</h3>
                    @forelse($o['interviews'] as $iv)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-b border-dark-700/60 last:border-0 text-sm">
                            <div><p class="text-dark-200">{{ $iv->type?->label() ?? 'Interview' }}@if($iv->is_practice) <span class="text-dark-500 text-xs">(practice)</span>@endif</p><p class="text-dark-500 text-xs">{{ $iv->created_at->format('j M Y') }} · {{ $iv->status?->label() ?? '' }}@if($iv->integrity_level) · integrity: {{ $iv->integrity_level }}@endif</p></div>
                            <div class="flex items-center gap-3">
                                @if($iv->overall_score !== null)<span class="font-semibold {{ $iv->overall_score >= 70 ? 'text-green-400' : ($iv->overall_score >= 50 ? 'text-amber-400' : 'text-red-400') }}">{{ round($iv->overall_score) }}%</span>@endif
                                <a href="{{ route('admin.interviews.show', $iv) }}" class="text-primary-400 text-xs">Open →</a>
                            </div>
                        </div>
                    @empty
                        <p class="text-dark-400 text-sm">No interviews yet.</p>
                    @endforelse
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="card p-5">
                        <h3 class="text-white font-semibold mb-3">Presentations</h3>
                        @forelse($o['presentations'] as $pz)
                            <div class="flex justify-between gap-2 py-1.5 text-sm"><a href="{{ route('admin.presentations.show', $pz) }}" class="text-dark-200 hover:text-primary-400 truncate">{{ $pz->title }}</a><span class="badge {{ $statusBadge($pz->status) }}">{{ $pz->statusLabel() }}</span></div>
                        @empty
                            <p class="text-dark-400 text-sm">None.</p>
                        @endforelse
                    </div>
                    <div class="card p-5">
                        <h3 class="text-white font-semibold mb-3">Employer briefs</h3>
                        @forelse($o['briefs'] as $b)
                            <div class="flex justify-between gap-2 py-1.5 text-sm"><a href="{{ route('admin.briefs.show', $b->brief_id) }}" class="text-dark-200 hover:text-primary-400">{{ $b->created_at->format('j M') }} submission</a><span class="badge {{ $statusBadge($b->status) }}">{{ str_replace('_', ' ', $b->status) }}</span></div>
                        @empty
                            <p class="text-dark-400 text-sm">None.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Money --}}
            <div x-show="tab === 'money'" x-cloak class="card p-5">
                <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">Fees</h3><a href="{{ route('admin.fees.create') }}" class="text-primary-400 text-xs">Assign a fee →</a></div>
                @forelse($o['fees'] as $fee)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-b border-dark-700/60 last:border-0 text-sm">
                        <div><a href="{{ route('admin.fees.show', $fee) }}" class="text-dark-200 hover:text-primary-400">{{ $fee->title }}</a><p class="text-dark-500 text-xs">{{ number_format($fee->amount_paid) }} of {{ number_format($fee->amount_total) }} {{ $fee->currency }} paid{{ $fee->final_due_date ? ' · due ' . $fee->final_due_date->format('j M Y') : '' }}</p></div>
                        <span class="badge {{ $statusBadge($fee->status) }}">{{ str_replace('_', ' ', $fee->status) }}</span>
                    </div>
                @empty
                    <p class="text-dark-400 text-sm">No fees.</p>
                @endforelse
            </div>

            {{-- Messages & sanctions --}}
            <div x-show="tab === 'messages'" x-cloak class="space-y-4">
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">Sanctions</h3><button type="button" class="btn btn-secondary text-xs" @click="modal = 'sanction'">⚖️ New sanction</button></div>
                    @forelse($o['sanctions'] as $s)
                        @php $m = $s->meta(); $ack = $s->announcement?->recipients->firstWhere('user_id', $fellow->id); @endphp
                        <div class="py-3 border-b border-dark-700/60 last:border-0 text-sm" x-data="{ lifting: false }">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-white">{{ $m['icon'] }} {{ $m['label'] }}
                                    @if($s->lifted_at)<span class="badge badge-success ml-1">lifted</span>@elseif(!$s->isInForce())<span class="badge badge-primary ml-1">ended</span>@elseif($s->level !== 'warning')<span class="badge badge-danger ml-1">in force</span>@endif
                                </p>
                                <p class="text-dark-500 text-xs">{{ $s->created_at->format('j M Y') }} by {{ $s->issuer?->name ?? 'team' }}{{ $s->ends_at ? ' · until ' . $s->ends_at->format('j M Y') : '' }}</p>
                            </div>
                            <p class="text-dark-300 mt-1">{{ $s->reason }}</p>
                            @if($ack)<p class="text-xs mt-1 {{ $ack->acknowledged_at ? 'text-green-400' : 'text-amber-400' }}">{{ $ack->acknowledged_at ? 'Acknowledged ' . $ack->acknowledged_at->diffForHumans() : ($ack->seen_at ? 'Seen, not yet acknowledged' : 'Not seen yet') }}</p>@endif
                            @if($s->lifted_at)<p class="text-dark-500 text-xs mt-1">Lifted {{ $s->lifted_at->format('j M Y') }} by {{ $s->lifter?->name ?? 'team' }}: {{ $s->lift_reason }}</p>@endif
                            @if(!$s->lifted_at && $s->isInForce())
                                <button type="button" class="text-primary-400 text-xs mt-1" @click="lifting = !lifting">{{ $s->level === 'warning' ? 'Withdraw this warning' : 'Lift' }}</button>
                                <form x-show="lifting" x-cloak method="POST" action="{{ route('admin.sanctions.lift', $s) }}" class="mt-2 flex gap-2">
                                    @csrf
                                    <input name="lift_reason" required minlength="5" class="form-input text-sm flex-1" placeholder="Why? (recorded)">
                                    <button class="btn btn-secondary text-xs">Confirm</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-dark-400 text-sm">No sanctions. Good.</p>
                    @endforelse
                </div>
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">Messages from the team</h3><button type="button" class="btn btn-secondary text-xs" @click="modal = 'message'">💬 New message</button></div>
                    @forelse($o['messages'] as $r)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2 border-b border-dark-700/60 last:border-0 text-sm">
                            <div><a href="{{ route('admin.follow-up.message', $r->announcement_id) }}" class="text-dark-200 hover:text-primary-400">{{ $r->announcement?->title }}</a><p class="text-dark-500 text-xs">{{ $r->created_at->format('j M Y') }} · {{ $r->announcement?->audience === 'fellow' ? 'to them only' : 'to ' . $r->announcement?->audience_label }} · from {{ $r->announcement?->sender?->name ?? 'team' }}</p></div>
                            <span class="text-xs {{ $r->acknowledged_at ? 'text-green-400' : ($r->seen_at ? 'text-amber-400' : 'text-dark-500') }}">{{ $r->acknowledged_at ? '✓ Read ' . $r->acknowledged_at->diffForHumans() : ($r->seen_at ? 'Seen, not confirmed' : 'Not seen yet') }}</span>
                        </div>
                    @empty
                        <p class="text-dark-400 text-sm">No messages sent yet.</p>
                    @endforelse
                </div>
                <div class="card p-5">
                    <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">Help requests</h3><a href="{{ route('admin.support.index', ['tab' => 'help']) }}" class="text-primary-400 text-xs">Answer on Support →</a></div>
                    @forelse($o['help'] as $h)
                        <div class="py-2 border-b border-dark-700/60 last:border-0 text-sm">
                            <p class="text-dark-200">{{ Str::limit($h->question, 200) }}</p>
                            <p class="text-xs {{ $h->status === 'open' ? 'text-amber-400' : 'text-dark-500' }}">{{ $h->created_at->diffForHumans() }}{{ $h->activity ? ' · ' . $h->activity->title : '' }} · {{ $h->status }}</p>
                        </div>
                    @empty
                        <p class="text-dark-400 text-sm">No help requests.</p>
                    @endforelse
                </div>
            </div>

            {{-- Score history --}}
            <div x-show="tab === 'history'" x-cloak class="card p-5">
                <h3 class="text-white font-semibold mb-3">Recorded changes</h3>
                @forelse($auditLogs as $log)
                    <div class="py-2 border-b border-dark-700/60 last:border-0 text-sm">
                        <div class="flex justify-between gap-2"><span class="text-dark-200">{{ str_replace('_', ' ', $log->action) }}</span><span class="text-dark-500 text-xs">{{ $log->created_at->diffForHumans() }}</span></div>
                        <p class="text-dark-400">{{ Str::limit($log->justification, 160) }}</p>
                        @if($log->admin)<p class="text-dark-500 text-xs">by {{ $log->admin->name }}</p>@endif
                    </div>
                @empty
                    <p class="text-dark-400 text-sm">Nothing recorded.</p>
                @endforelse
            </div>
        </div>

        {{-- Sidebar: notes and facts --}}
        <div class="space-y-4">
            <div class="card p-5">
                <div class="flex items-center justify-between mb-3"><h3 class="text-white font-semibold">📝 Notes & follow-ups</h3><button type="button" class="text-primary-400 text-xs" @click="modal = 'note'">+ Add</button></div>
                <p class="text-dark-500 text-xs mb-3">Private to the team. A note with a date shows on the Follow-up page that day.</p>
                @forelse($o['notes'] as $n)
                    <div class="py-2 border-b border-dark-700/60 last:border-0 text-sm" x-data="{ closing: false }">
                        <p class="text-dark-200 whitespace-pre-line">{{ $n->body }}</p>
                        <p class="text-dark-500 text-xs mt-1">{{ $n->author?->name ?? 'team' }} · {{ $n->created_at->format('j M Y') }}</p>
                        @if($n->follow_up_on)
                            @if($n->follow_up_done_at)
                                <p class="text-green-400 text-xs mt-1">✓ Followed up {{ $n->follow_up_done_at->format('j M') }}{{ $n->doneBy ? ' by ' . $n->doneBy->name : '' }}</p>
                            @else
                                <p class="text-xs mt-1 {{ $n->isOverdue() ? 'text-red-400' : 'text-amber-400' }}">⏰ Follow up {{ $n->follow_up_on->isToday() ? 'today' : $n->follow_up_on->format('D j M') }}{{ $n->isOverdue() ? ' (overdue)' : '' }}
                                    · <button type="button" class="text-primary-400" @click="closing = !closing">Mark done</button></p>
                                <form x-show="closing" x-cloak method="POST" action="{{ route('admin.notes.done', $n) }}" class="mt-2 space-y-2">
                                    @csrf
                                    <input name="outcome" class="form-input text-sm" placeholder="What happened? (optional, saved as a note)">
                                    <button class="btn btn-secondary text-xs">Done</button>
                                </form>
                            @endif
                        @endif
                        @if($n->author_id === auth()->id())
                            <form method="POST" action="{{ route('admin.notes.destroy', $n) }}" onsubmit="return confirm('Delete this note?')" class="inline">
                                @csrf @method('DELETE')
                                <button class="text-dark-500 hover:text-red-400 text-xs">Delete</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-dark-400 text-sm">No notes yet.</p>
                @endforelse
            </div>

            <div class="card p-5 text-sm space-y-2">
                <h3 class="text-white font-semibold mb-1">About</h3>
                <p class="text-dark-400">Track: <span class="text-dark-200">{{ $o['track']?->name ?? '—' }}</span></p>
                @if($o['pathway'])<p class="text-dark-400">Pathway: <span class="text-dark-200">{{ $o['pathway'] }}</span></p>@endif
                <p class="text-dark-400">Career Capital: <span class="text-dark-200">{{ number_format(min($o['enrolment']?->score ?? 0, 100), 1) }}% · {{ ucfirst($o['enrolment']?->tier ?? 'rookie') }}</span></p>
                <p class="text-dark-400">Cohort: <span class="text-dark-200">{{ $fellow->cohorts->pluck('name')->implode(', ') ?: '—' }}</span></p>
                <p class="text-dark-400">Program: <span class="text-dark-200">{{ $fellow->currentProgram?->name ?? '—' }}</span></p>
                <p class="text-dark-400">Support buddy: <span class="text-dark-200">{{ $o['buddy']?->name ?? '—' }}</span></p>
                @if($fellow->internshipProfile)
                    <p class="text-dark-400">Internship: <a href="{{ route('admin.internships.show', $fellow->internshipProfile) }}" class="text-primary-400">{{ str_replace('_', ' ', $fellow->internshipProfile->status) }}</a>
                        @if($fellow->internshipProfile->approved_end_date)<span class="text-dark-500 text-xs">(ends {{ $fellow->internshipProfile->approved_end_date->format('j M Y') }})</span>@endif</p>
                @endif
                <p class="text-dark-400">Joined: <span class="text-dark-200">{{ $fellow->created_at->format('j M Y') }}</span></p>
                @if($fellow->location)<p class="text-dark-400">Location: <span class="text-dark-200">{{ $fellow->location }}</span></p>@endif
                @if($fellow->github_url)<p class="text-dark-400">GitHub: <a href="{{ $fellow->github_url }}" target="_blank" rel="noopener" class="text-primary-400 break-all">{{ $fellow->github_url }}</a></p>@endif
            </div>
        </div>
    </div>

    {{-- Modals --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="modal = null">
        <div class="absolute inset-0 bg-black/70" @click="modal = null"></div>

        {{-- Message --}}
        <form x-show="modal === 'message'" method="POST" action="{{ route('admin.follow-up.send') }}" class="relative w-full max-w-lg bg-dark-800 border border-dark-700 rounded-2xl p-6 space-y-3">
            @csrf
            <input type="hidden" name="audience" value="fellow"><input type="hidden" name="audience_id" value="{{ $fellow->id }}">
            <h3 class="text-white text-lg font-semibold">💬 Message {{ $fellow->name }}</h3>
            <p class="text-dark-400 text-sm">It pops up on their next page and stays until they press "I've read this". You will see when they read it.</p>
            <div><label class="form-label">Title</label><input name="title" required maxlength="160" class="form-input" placeholder="e.g. Let's get you back on track"></div>
            <div><label class="form-label">Message</label><textarea name="body" required minlength="10" rows="5" class="form-input" placeholder="Write it as you would say it to them."></textarea></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="form-label">Link (optional)</label><input name="action_url" type="url" class="form-input" placeholder="{{ route('curriculum.index') }}"></div>
                <div><label class="form-label">Button text</label><input name="action_label" maxlength="60" class="form-input" placeholder="Open my curriculum"></div>
            </div>
            <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-ghost" @click="modal = null">Cancel</button><button class="btn btn-primary">Send</button></div>
        </form>

        {{-- Note --}}
        <form x-show="modal === 'note'" method="POST" action="{{ route('admin.fellows.notes.store', $fellow) }}" class="relative w-full max-w-lg bg-dark-800 border border-dark-700 rounded-2xl p-6 space-y-3">
            @csrf
            <h3 class="text-white text-lg font-semibold">📝 Note about {{ $fellow->name }}</h3>
            <p class="text-dark-400 text-sm">Only the team sees notes. Add a date to be reminded to follow up.</p>
            <div><label class="form-label">Note</label><textarea name="body" required rows="4" class="form-input" placeholder="e.g. Called her: no internet at home this week, will use the library on Thursday."></textarea></div>
            <div><label class="form-label">Follow up on (optional)</label><input type="date" name="follow_up_on" min="{{ today()->toDateString() }}" class="form-input"></div>
            <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-ghost" @click="modal = null">Cancel</button><button class="btn btn-primary">Save note</button></div>
        </form>

        {{-- Sanction --}}
        <form x-show="modal === 'sanction'" method="POST" action="{{ route('admin.fellows.sanctions.store', $fellow) }}" class="relative w-full max-w-lg bg-dark-800 border border-dark-700 rounded-2xl p-6 space-y-3 max-h-[90vh] overflow-y-auto">
            @csrf
            <h3 class="text-white text-lg font-semibold">⚖️ Sanction {{ $fellow->name }}</h3>
            <p class="text-dark-400 text-sm">Every step is recorded with your name and reason, the fellow is told why, and it can be lifted later.</p>
            <div class="space-y-2">
                @foreach($levels as $key => $l)
                    <label class="flex gap-3 rounded-lg border border-dark-700 p-3 cursor-pointer" :class="level === '{{ $key }}' ? 'border-primary-500 bg-primary-500/10' : ''">
                        <input type="radio" name="level" value="{{ $key }}" x-model="level" class="mt-1">
                        <span><span class="text-white font-medium">{{ $l['icon'] }} {{ $l['label'] }}</span><span class="block text-dark-400 text-xs mt-0.5">{{ $l['effect'] }}</span></span>
                    </label>
                @endforeach
            </div>
            <div><label class="form-label">Reason (the fellow sees this)</label><textarea name="reason" required minlength="15" rows="3" class="form-input" placeholder="e.g. Submitted a classmate's notebook as your own for Chapter 3."></textarea></div>
            <div x-show="level === 'hold' || level === 'suspension'">
                <label class="form-label">Until <span x-text="level === 'suspension' ? '(required)' : '(optional: empty means until lifted)'"></span></label>
                <input type="date" name="ends_on" min="{{ today()->addDay()->toDateString() }}" class="form-input" :required="level === 'suspension'">
            </div>
            <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-ghost" @click="modal = null">Cancel</button><button class="btn btn-primary">Apply</button></div>
        </form>

        {{-- Switch off --}}
        <form x-show="modal === 'off'" method="POST" action="{{ route('admin.fellows.toggle-status', $fellow) }}" class="relative w-full max-w-lg bg-dark-800 border border-dark-700 rounded-2xl p-6 space-y-3">
            @csrf
            <h3 class="text-white text-lg font-semibold">Switch off {{ $fellow->name }}'s account</h3>
            <p class="text-dark-400 text-sm">They are signed out at once and cannot sign in. This is recorded as a removal and can be undone with "Switch back on". For a time-limited break, use a suspension instead.</p>
            <div><label class="form-label">Reason (recorded, and shown to them at sign-in)</label><textarea name="reason" required minlength="15" rows="3" class="form-input"></textarea></div>
            <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-ghost" @click="modal = null">Cancel</button><button class="btn btn-primary">Switch off</button></div>
        </form>
    </div>
</div>
@endsection
