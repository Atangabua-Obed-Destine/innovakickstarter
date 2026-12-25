@extends('layouts.app')

@section('title', 'Fellows')

@section('content')
@php
    $statusOptions = ['' => 'Everyone', 'active' => 'Active', 'quiet' => 'Quiet 7+ days', 'follow_up' => 'Follow-up due', 'warned' => 'Warned (90 days)', 'hold' => 'On hold (team)', 'suspended' => 'Suspended', 'inactive' => 'Switched off'];
    $sortOptions = ['' => 'Newest first', 'active' => 'Last active', 'lessons' => 'Most lessons done', 'name' => 'Name'];
@endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Fellows</h1>
            <p class="text-dark-400">{{ $fellows->total() }} {{ Str::plural('fellow', $fellows->total()) }}. Open a fellow to see everything they do and to follow them up.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.follow-up.index') }}" class="btn btn-secondary">📋 Follow-up</a>
            <a href="{{ route('admin.follow-up.index', ['tab' => 'messages']) }}#compose" class="btn btn-secondary">💬 Message a group</a>
            <a href="{{ route('admin.users.create') }}" class="btn btn-primary">+ Add a user</a>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.fellows.index') }}" class="card p-4 flex flex-col lg:flex-row gap-3">
        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email or phone" aria-label="Name, email or phone" class="form-input flex-1 lg:min-w-56">
        <select name="track_id" class="form-input lg:w-52">
            <option value="">All tracks</option>
            @foreach($tracks as $track)
                <option value="{{ $track->id }}" @selected(($filters['track_id'] ?? '') == $track->id)>{{ $track->name }}</option>
            @endforeach
        </select>
        <select name="status" class="form-input lg:w-48">
            @foreach($statusOptions as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        <select name="sort" class="form-input lg:w-44">
            @foreach($sortOptions as $v => $l)<option value="{{ $v }}" @selected(($filters['sort'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        <button type="submit" class="btn btn-primary">Filter</button>
        @if(array_filter($filters ?? []))
            <a href="{{ route('admin.fellows.index') }}" class="btn btn-ghost">Clear</a>
        @endif
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-dark-800 text-dark-400">
                    <tr>
                        <th class="text-left py-3 px-4 font-medium">Fellow</th>
                        <th class="text-left py-3 px-4 font-medium">Track</th>
                        <th class="text-center py-3 px-4 font-medium">Lessons done</th>
                        <th class="text-center py-3 px-4 font-medium">Last active</th>
                        <th class="text-center py-3 px-4 font-medium">Weekly bar</th>
                        <th class="text-left py-3 px-4 font-medium">Status</th>
                        <th class="text-right py-3 px-4 font-medium"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-dark-700">
                    @forelse($fellows as $fellow)
                        @php
                            $active = $fellow->last_active_day ? \Illuminate\Support\Carbon::parse($fellow->last_active_day) : null;
                            $quietDays = $active ? (int) $active->startOfDay()->diffInDays(today()) : null;
                            $ip = $fellow->internshipProfile;
                        @endphp
                        <tr class="hover:bg-dark-800/50">
                            <td class="py-3 px-4">
                                <a href="{{ route('admin.fellows.show', $fellow) }}" class="text-white font-medium hover:text-primary-400">{{ $fellow->name }}</a>
                                <p class="text-dark-500 text-xs">{{ $fellow->email }}</p>
                                @if($ip)
                                    <a href="{{ route('admin.internships.show', $ip) }}" class="text-xs text-dark-400 hover:text-primary-400">Internship: {{ str_replace('_', ' ', $ip->status) }}</a>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <p class="text-dark-200">{{ $fellow->primaryTrack?->track?->name ?? 'No track' }}</p>
                                <p class="text-dark-500 text-xs">{{ ucfirst($fellow->primaryTrack?->tier ?? 'rookie') }} · Career Capital {{ number_format(min($fellow->primaryTrack?->score ?? 0, 100), 0) }}%</p>
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="text-white font-semibold">{{ $fellow->lessons_done }}</span>
                                @if($fellow->lessons_waiting > 0)
                                    <p class="text-xs text-purple-400">{{ $fellow->lessons_waiting }} waiting review</p>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($active)
                                    <span class="{{ $quietDays >= 7 ? 'text-red-400' : ($quietDays >= 3 ? 'text-amber-400' : 'text-green-400') }}">{{ $quietDays === 0 ? 'Today' : ($quietDays === 1 ? 'Yesterday' : $quietDays . ' days ago') }}</span>
                                @else
                                    <span class="text-dark-500">No activity yet</span>
                                @endif
                                <p class="text-dark-500 text-xs">signed in {{ $fellow->last_login_at ? $fellow->last_login_at->diffForHumans() : 'never' }}</p>
                            </td>
                            <td class="py-3 px-4 text-center">
                                @if($fellow->last_bar_met === null)
                                    <span class="text-dark-500">—</span>
                                @elseif($fellow->last_bar_met)
                                    <span class="text-green-400">Met</span>
                                @else
                                    <span class="text-red-400">Missed</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <div class="flex flex-wrap gap-1">
                                    @if(!$fellow->is_active)
                                        <span class="badge badge-danger">Switched off</span>
                                    @elseif($fellow->suspended_at)
                                        <span class="badge badge-danger">Suspended</span>
                                    @else
                                        <span class="badge badge-success">Active</span>
                                    @endif
                                    @if($fellow->hold_count > 0)<span class="badge badge-warning">On hold</span>@endif
                                    @if($fellow->warning_count > 0)<span class="badge badge-warning">⚠️ {{ $fellow->warning_count }}</span>@endif
                                    @if($fellow->follow_ups_due > 0)<span class="badge badge-primary">Follow-up due</span>@endif
                                </div>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <a href="{{ route('admin.fellows.show', $fellow) }}" class="btn btn-secondary text-xs">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12 text-center text-dark-400">No fellows match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-dark-700">{{ $fellows->links() }}</div>
    </div>
</div>
@endsection
