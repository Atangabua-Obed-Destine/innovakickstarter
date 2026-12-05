@extends('layouts.app')
@section('title', $programme->name . ' · settings')
@section('content')
@php
    $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500';
    $small = 'bg-dark-800 border border-dark-600 rounded-lg px-2 py-1 text-white text-xs focus:border-primary-500';
    $flags = ['is_stakeholder' => 'Stakeholder', 'is_tester' => 'Tester', 'is_trainer' => 'Trainer', 'is_signatory' => 'Signatory', 'is_finance' => 'Finance'];
@endphp
<div class="space-y-5" x-data="{ tab: 'people' }">
    @include('readiness._header', ['tab' => 'admin'])

    @if($cred = session('credentials'))
        <div class="card p-5" style="border-color: rgba(245,158,11,.5)" x-data="{ copied: false }">
            <p class="text-amber-300 font-semibold">🔑 Login details for {{ $cred['name'] }} — shown only once</p>
            @php $msg = "Hello {$cred['name']}, your account for the {$programme->name} is ready.\nLogin: {$cred['url']}\nEmail: {$cred['email']}\nTemporary password: {$cred['password']}\nPlease change your password after logging in (menu: Change password)."; @endphp
            <pre class="mt-2 p-3 rounded-lg bg-dark-800 text-dark-200 text-sm" style="white-space: pre-wrap">{{ $msg }}</pre>
            <button type="button" class="btn btn-secondary text-sm mt-2" @click="navigator.clipboard.writeText(@js($msg)); copied = true" x-text="copied ? 'Copied ✓' : 'Copy message (for WhatsApp)'"></button>
        </div>
    @endif

    @if($many = session('credentials_many'))
        @if(count($many['people']))
            <div class="card p-5" style="border-color: rgba(245,158,11,.5)">
                <p class="text-amber-300 font-semibold">🔑 Login details for {{ count($many['people']) }} new {{ Str::plural('account', count($many['people'])) }}: shown only once</p>
                <p class="text-dark-400 text-xs">Copy each message and send it to that person (e.g. on WhatsApp). If you lose one, use "Reset password" on the person's row.</p>
                <div class="mt-3 space-y-2">
                    @foreach($many['people'] as $c)
                        @php $msg = "Hello {$c['name']}, your account for the {$programme->name} is ready.
Login: {$many['url']}
Email: {$c['email']}
Temporary password: {$c['password']}
Please change your password after logging in (menu: Change password)."; @endphp
                        <div class="flex flex-wrap items-center justify-between gap-2 p-2 rounded-lg bg-dark-800" x-data="{ copied: false }">
                            <span class="text-dark-200 text-sm">{{ $c['name'] }} <span class="text-dark-500">· {{ $c['email'] }}</span></span>
                            <button type="button" class="btn btn-secondary text-xs" @click="navigator.clipboard.writeText(@js($msg)); copied = true" x-text="copied ? 'Copied ✓' : 'Copy message'"></button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
    @if($problems = session('add_problems'))
        <div class="card p-4" style="border-color: rgba(239,68,68,.4)">
            <p class="text-red-300 font-semibold text-sm">Lines not added. Fix them in the box below and add again:</p>
            <ul class="mt-1 text-red-300 text-sm list-disc pl-4">@foreach($problems as $pr)<li>{{ $pr }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- What is still missing before people can start --}}
    <details class="card p-5" @if($setup['done'] < $setup['total']) open @endif>
        <summary class="cursor-pointer flex flex-wrap items-center justify-between gap-2">
            <span class="text-white font-semibold">🧭 Setup checklist: {{ $setup['done'] }} of {{ $setup['total'] }} in place</span>
            <span class="text-dark-400 text-xs">So nobody starts lost</span>
        </summary>
        <div class="mt-3 divide-y divide-dark-700">
            @foreach($setup['rows'] as $row)
                <div class="py-2 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="text-sm {{ $row['ok'] ? 'text-dark-200' : 'text-white' }}">{{ $row['ok'] ? '✅' : '⬜' }} {{ $row['label'] }} <span class="text-dark-500">· {{ $row['detail'] }}</span></p>
                        @unless($row['ok'])<p class="text-dark-400 text-xs mt-0.5 pl-6">{{ $row['hint'] }}</p>@endunless
                    </div>
                </div>
            @endforeach
        </div>
    </details>

    <div class="flex flex-wrap gap-2">
        @foreach(['people' => '👥 People (' . $members->where('status', 'active')->count() . ')', 'content' => '📘 Roles & apps', 'settings' => '⚙️ Settings & exit criteria'] as $k => $l)
            <button type="button" @click="tab = '{{ $k }}'" :class="tab === '{{ $k }}' ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300 hover:bg-dark-600'" class="px-4 py-2 rounded-lg text-sm font-medium">{{ $l }}</button>
        @endforeach
    </div>

    {{-- PEOPLE --}}
    <div x-show="tab === 'people'" class="space-y-4">
        <form method="POST" action="{{ route('admin.readiness.members.store', $programme) }}" class="card p-5 space-y-3">
            @csrf
            <p class="text-white font-semibold">Add a person</p>
            <p class="text-dark-400 text-xs">If the email already has an account (e.g. a fellow who will test), it is added as it is. Otherwise a client account is created with a temporary password you can send on WhatsApp.</p>
            <div class="grid gap-2 sm:grid-cols-3">
                <input name="name" class="{{ $input }}" required maxlength="120" placeholder="Full name" value="{{ old('name') }}">
                <input name="email" type="email" class="{{ $input }}" required placeholder="Email (login)" value="{{ old('email') }}">
                <input name="phone" class="{{ $input }}" maxlength="30" placeholder="Phone" value="{{ old('phone') }}">
                <input name="organisation" class="{{ $input }}" maxlength="120" placeholder="Organisation (E-RIDE, I-NNOVA, agency…)" value="{{ old('organisation') }}">
                <select name="role_id" class="{{ $input }}"><option value="">Role to train for (none: tester only)</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id') == $r->id)>{{ $r->name }}</option>@endforeach</select>
                <input name="play_email" type="email" class="{{ $input }}" placeholder="Google account for Play testing" value="{{ old('play_email') }}">
            </div>
            <div class="flex flex-wrap gap-4">@foreach($flags as $f => $l)<label class="flex items-center gap-2 text-dark-300 text-sm"><input type="checkbox" name="{{ $f }}" value="1" @checked(old($f))> {{ $l }}</label>@endforeach</div>
            <p class="text-dark-500 text-xs">Stakeholder: follows the overview, readiness dashboard and all reports, and can give input. Trainer: confirms checklists and triages reports. Signatory: signs the results for their organisation. Finance: settles test payments.</p>
            <button class="btn btn-primary text-sm">Add</button>
        </form>

        <details class="card p-5" @if(session('add_problems')) open @endif>
            <summary class="cursor-pointer text-white font-semibold">Add many people at once</summary>
            <form method="POST" action="{{ route('admin.readiness.members.many', $programme) }}" class="space-y-3 mt-3">
                @csrf
                <p class="text-dark-400 text-xs">One person per line, fields separated by commas (or paste rows from a spreadsheet):<br>
                    <span class="text-dark-200 font-mono">Name, email, phone, organisation, role, flags, Play email</span><br>
                    Flags are words separated by spaces: <span class="font-mono">tester trainer signatory finance stakeholder</span>. Leave a field empty if it does not apply. Lines starting with # are ignored.</p>
                <p class="text-dark-500 text-xs">Role keys: @foreach($roles as $r)<span class="font-mono text-dark-300">{{ $r->key }}</span> ({{ $r->name }})@if(!$loop->last), @endif @endforeach</p>
                <textarea name="people" rows="8" class="{{ $input }} font-mono" maxlength="50000" placeholder="Jane Doe, jane@example.com, +237 6xx xxx xxx, E-RIDE, eride-admin, stakeholder signatory,&#10;John Tester, john@example.com, , I-NNOVA fellows, , tester, john.tester@gmail.com">{{ old('people') }}</textarea>
                <button class="btn btn-primary text-sm">Add everyone</button>
            </form>
        </details>

        <div class="card p-4 overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-dark-400 text-left"><th class="py-1 pr-4">Person</th><th class="pr-4">Role · organisation</th><th class="pr-4">Progress</th><th class="pr-4">Flags</th><th></th></tr></thead>
                @forelse($members as $m)
                    @php $rd = $readiness[$m->id]; @endphp
                    <tbody x-data="{ edit: false }">
                    <tr style="vertical-align: top" class="border-t border-dark-700 {{ $m->status === 'removed' ? 'opacity-50' : '' }}">
                        <td class="py-2 pr-4"><p class="text-white">{{ $m->user->name }}</p><p class="text-dark-500 text-xs">{{ $m->user->email }} · {{ $m->user->role->label() }}</p>@if($m->play_email)<p class="text-dark-500 text-xs">Play: {{ $m->play_email }}</p>@endif</td>
                        <td class="pr-4 text-dark-200">{{ $m->role?->name ?? '—' }}<p class="text-dark-500 text-xs">{{ $m->organisation }}</p></td>
                        <td class="pr-4">@if($m->role_id)<span class="{{ $rd['ready'] ? 'text-green-400' : 'text-dark-200' }}">{{ $rd['ready'] ? '✅ ready' : $rd['percent'] . '%' }}</span>@else<span class="text-dark-500">—</span>@endif
                            @foreach($testers->get($m->id, collect()) as $t)<p class="text-dark-500 text-xs">{{ $apps->firstWhere('id', $t->app_id)?->name }}: day {{ $t->daysIn() }}{{ $t->confirmed_at ? ' ✅' : '' }}</p>@endforeach
                        </td>
                        <td class="pr-4 text-xs text-dark-300">{{ collect($flags)->filter(fn ($l, $f) => $m->$f)->implode(', ') ?: '—' }}</td>
                        <td class="text-right"><button type="button" class="text-primary-400 text-xs" @click="edit = !edit">Edit</button></td>
                    </tr>
                    <tr x-show="edit" x-cloak class="bg-dark-800">
                        <td colspan="5" class="p-3">
                            <form method="POST" action="{{ route('admin.readiness.members.update', [$programme, $m]) }}" class="flex flex-wrap items-center gap-2">
                                @csrf @method('PUT')
                                <select name="role_id" class="{{ $small }}"><option value="">No role</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected($m->role_id === $r->id)>{{ $r->name }}</option>@endforeach</select>
                                <input name="organisation" value="{{ $m->organisation }}" class="{{ $small }}" placeholder="Organisation">
                                <input name="play_email" value="{{ $m->play_email }}" class="{{ $small }}" placeholder="Play Google account">
                                @foreach($flags as $f => $l)<label class="text-xs text-dark-300"><input type="checkbox" name="{{ $f }}" value="1" @checked($m->$f)> {{ $l }}</label>@endforeach
                                <select name="status" class="{{ $small }}"><option value="active" @selected($m->status === 'active')>Active</option><option value="removed" @selected($m->status === 'removed')>Removed</option></select>
                                <button class="btn btn-primary text-xs">Save</button>
                            </form>
                            @if($m->user->role === \App\Enums\UserRole::CLIENT)
                                <form method="POST" action="{{ route('admin.readiness.members.password', [$programme, $m]) }}" class="mt-2" onsubmit="return confirm('Create a new temporary password for {{ addslashes($m->user->name) }}?')">@csrf<button class="text-dark-400 hover:text-white text-xs">🔑 New temporary password</button></form>
                            @endif
                        </td>
                    </tr>
                    </tbody>
                @empty
                    <tbody><tr><td colspan="5" class="py-4 text-dark-400">No one yet.</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>

    {{-- ROLES & APPS --}}
    <div x-show="tab === 'content'" x-cloak class="space-y-4">
        <div class="card p-5">
            <p class="text-white font-semibold">Roles</p>
            <p class="text-dark-400 text-xs">Lessons, questions and checklists are imported from the private content file: <code>php artisan readiness:import {{ $programme->slug }}</code></p>
            <div class="mt-3 space-y-1">
                @forelse($roles as $r)
                    <details class="py-1">
                        <summary class="text-dark-200 text-sm cursor-pointer">{{ $r->name }} <span class="text-dark-500">· {{ $r->modules_count }} lessons · {{ $r->checklist_count }} checklist items</span></summary>
                        <div class="mt-1 mb-2 ml-4 space-y-1">
                            @foreach($r->modules as $i => $mod)
                                <a href="{{ route('readiness.module', [$programme, $mod]) }}" class="block text-primary-400 hover:text-primary-300 text-sm">{{ $i + 1 }}. {{ $mod->title }} <span class="text-dark-500">· {{ $mod->questions_count }} questions</span></a>
                            @endforeach
                        </div>
                    </details>
                @empty<p class="text-dark-400 text-sm">No roles imported yet.</p>@endforelse
                <p class="text-dark-500 text-xs mt-2">Open any lesson to review it as it appears to trainees (as admin you can read every role without changing your own).</p>
            </div>
            <p class="text-dark-400 text-xs mt-3">{{ $components->count() }} system parts and {{ $milestones->count() }} milestones — their status is kept up to date on the <a class="text-primary-400" href="{{ route('readiness.overview', $programme) }}">Overview</a>.</p>
        </div>
        @foreach($apps as $a)
            <form method="POST" action="{{ route('admin.readiness.apps.update', [$programme, $a]) }}" class="card p-5 space-y-2">
                @csrf @method('PUT')
                <p class="text-white font-semibold">{{ $a->name }} <span class="text-dark-500 text-sm font-normal">· {{ $a->package }} · {{ $a->tasks_count }} daily tasks</span></p>
                <div class="grid gap-2 sm:grid-cols-4">
                    <input name="play_test_url" value="{{ $a->play_test_url }}" class="{{ $input }} sm:col-span-2" placeholder="Play opt-in link (https://play.google.com/apps/testing/…)">
                    <label class="text-dark-400 text-xs">Testers needed<input name="required_testers" type="number" value="{{ $a->required_testers }}" class="{{ $input }}"></label>
                    <label class="text-dark-400 text-xs">Days in a row<input name="required_days" type="number" value="{{ $a->required_days }}" class="{{ $input }}"></label>
                    <label class="text-dark-400 text-xs">Test started on<input name="started_on" type="date" value="{{ $a->started_on?->toDateString() }}" class="{{ $input }}"></label>
                </div>
                <button class="btn btn-primary text-sm">Save</button>
            </form>
        @endforeach
    </div>

    {{-- SETTINGS --}}
    <form x-show="tab === 'settings'" x-cloak method="POST" action="{{ route('admin.readiness.update', $programme) }}" class="card p-5 space-y-4">
        @csrf @method('PUT')
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-dark-300 text-sm">Name<input name="name" value="{{ $programme->name }}" class="{{ $input }} mt-1" required></label>
            <label class="text-dark-300 text-sm">Client<input name="client_name" value="{{ $programme->client_name }}" class="{{ $input }} mt-1" required></label>
            <label class="text-dark-300 text-sm">Status
                <select name="status" class="{{ $input }} mt-1">@foreach(\App\Models\Readiness\Programme::STATUSES as $k => $l)<option value="{{ $k }}" @selected($programme->status === $k)>{{ $l }}</option>@endforeach</select>
                <span class="text-dark-500 text-xs">People only see the programme when it is Active (or Signed off).</span>
            </label>
            <label class="text-dark-300 text-sm">Launch target<input name="launch_target_on" type="date" value="{{ $programme->launch_target_on?->toDateString() }}" class="{{ $input }} mt-1"></label>
            <label class="text-dark-300 text-sm sm:col-span-2">Description<textarea name="description" rows="2" class="{{ $input }} mt-1">{{ $programme->description }}</textarea></label>
            <label class="text-dark-300 text-sm sm:col-span-2">Help contact (everyone sees it on their start page)<input name="help_contact" value="{{ $programme->setting('help_contact') }}" maxlength="300" class="{{ $input }} mt-1" placeholder="e.g. Test lead: name, WhatsApp +237 6xx xx xx xx (8am to 6pm)"></label>
        </div>
        <div>
            <p class="text-white font-semibold">Exit criteria (agree these in writing with the client before testing starts)</p>
            <div class="grid gap-3 sm:grid-cols-3 mt-2">
                <label class="text-dark-300 text-sm">Open S1 allowed<input name="exit[max_open_s1]" type="number" min="0" value="{{ $exit['max_open_s1'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Open S2 allowed<input name="exit[max_open_s2]" type="number" min="0" value="{{ $exit['max_open_s2'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">% ready in every role<input name="exit[min_ready_percent]" type="number" min="0" max="100" value="{{ $exit['min_ready_percent'] }}" class="{{ $input }} mt-1"></label>
            </div>
            <div class="flex flex-wrap gap-4 mt-2">
                <label class="text-dark-300 text-sm"><input type="checkbox" name="exit[s3_need_workaround]" value="1" @checked($exit['s3_need_workaround'])> Every S3 fixed or accepted with a workaround</label>
                <label class="text-dark-300 text-sm"><input type="checkbox" name="exit[must_changes_done]" value="1" @checked($exit['must_changes_done'])> "Must have" change requests done</label>
                <label class="text-dark-300 text-sm"><input type="checkbox" name="exit[payments_settled]" value="1" @checked($exit['payments_settled'])> All test payments settled</label>
            </div>
            <p class="text-dark-500 text-xs mt-1">Checklist items marked as launch gates in the content (e.g. the backup restore test) must also be confirmed. Each app's closed test must reach its testers and days.</p>
        </div>
        <div>
            <p class="text-white font-semibold">Deadlines (working days)</p>
            <div class="grid gap-3 sm:grid-cols-4 mt-2">
                <label class="text-dark-300 text-sm">Fix S1<input name="sla[s1]" type="number" min="1" value="{{ $sla['s1'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Fix S2<input name="sla[s2]" type="number" min="1" value="{{ $sla['s2'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Fix S3<input name="sla[s3]" type="number" min="1" value="{{ $sla['s3'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Incident report<input name="sla[incident_report]" type="number" min="1" value="{{ $sla['incident_report'] }}" class="{{ $input }} mt-1"></label>
            </div>
        </div>
        <div>
            <p class="text-white font-semibold">Test payments (FCFA)</p>
            <div class="grid gap-3 sm:grid-cols-3 mt-2">
                <label class="text-dark-300 text-sm">Smallest<input name="pay[min]" type="number" value="{{ $pay['min'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Largest<input name="pay[max]" type="number" value="{{ $pay['max'] }}" class="{{ $input }} mt-1"></label>
                <label class="text-dark-300 text-sm">Total per tester<input name="pay[max_per_tester]" type="number" value="{{ $pay['max_per_tester'] }}" class="{{ $input }} mt-1"></label>
            </div>
        </div>
        <label class="block text-dark-300 text-sm">What reports can be about (one per line; empty = the apps plus "Admin panel", "Partner portal", "Other")
            <textarea name="areas" rows="5" class="{{ $input }} mt-1">{{ implode("\n", (array) $programme->setting('areas', [])) }}</textarea></label>
        <button class="btn btn-primary">Save settings</button>
    </form>
</div>
@endsection
