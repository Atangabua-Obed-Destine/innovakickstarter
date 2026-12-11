@extends('layouts.app')

@section('title', 'Review Queue')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Curriculum Review Queue</h1>
            <p class="text-dark-400 mt-1">Review fellow submissions, approve or request revisions</p>
        </div>
        <div>
            <form method="GET" action="{{ route('admin.curriculum.reviews') }}" class="flex items-center gap-3">
                <select name="status" onchange="this.form.submit()"
                        class="bg-dark-800 border border-dark-600 rounded-lg px-4 py-2 text-white text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                    <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="reviewed" {{ $statusFilter === 'reviewed' ? 'selected' : '' }}>Reviewed (Approved/Rejected)</option>
                </select>
                <select name="track_id" onchange="this.form.submit()"
                        class="bg-dark-800 border border-dark-600 rounded-lg px-4 py-2 text-white text-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                    <option value="">All Tracks</option>
                    @foreach($tracks as $t)
                        <option value="{{ $t->id }}" {{ ($track?->id ?? '') === $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    @if(session('success'))
    <div class="p-4 bg-green-500/10 border border-green-500/30 rounded-xl text-green-400">
        {{ session('success') }}
    </div>
    @endif

    @if($statusFilter === 'pending' && $updates->isNotEmpty())
    <div class="card p-0 overflow-hidden border border-primary-500/30">
        <div class="px-6 py-4 border-b border-dark-700">
            <h2 class="text-white font-semibold">✏️ Updates to approved work ({{ $updates->count() }})</h2>
            <p class="text-dark-400 text-sm">Fellows improved work that was already approved. Their approved version and points stay until you accept an update; an accepted update can raise the points, never lower them.</p>
        </div>
        <table class="w-full">
            <tbody class="divide-y divide-dark-700">
                @foreach($updates as $u)
                <tr class="hover:bg-dark-800/50 transition">
                    <td class="px-6 py-3 text-white text-sm font-medium">{{ $u->fellow->name ?? 'Unknown' }}</td>
                    <td class="px-6 py-3 text-dark-300 text-sm">{{ $u->progress->curriculumActivity->title ?? '—' }}</td>
                    <td class="px-6 py-3 text-dark-400 text-sm">{{ $u->progress->curriculumActivity->track->name ?? '' }}</td>
                    <td class="px-6 py-3 text-dark-400 text-sm">now {{ (int) $u->previous_points }}/{{ $u->progress->curriculumActivity->points ?? 0 }} pts</td>
                    <td class="px-6 py-3 text-dark-400 text-sm">{{ $u->submitted_at->diffForHumans() }}</td>
                    <td class="px-6 py-3 text-right"><a href="{{ route('admin.curriculum.updates.show', $u) }}" class="btn-primary text-sm">Review update</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    @if($pendingReviews->count() > 0)
    <div class="card overflow-hidden">
        <table class="w-full">
            <thead>
                <tr class="border-b border-dark-700 text-left">
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">Fellow</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">Activity</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">Track</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">Submitted</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider">{{ $statusFilter === 'reviewed' ? 'Reviewed By' : 'Peer' }}</th>
                    <th class="px-6 py-3 text-dark-400 text-xs font-medium uppercase tracking-wider"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-dark-700">
                @foreach($pendingReviews as $progress)
                <tr class="hover:bg-dark-800/50 transition">
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-primary-500/20 flex items-center justify-center text-primary-400 text-sm font-bold">
                                {{ strtoupper(substr($progress->fellow->name ?? 'U', 0, 1)) }}
                            </div>
                            <div>
                                <p class="text-white text-sm font-medium">{{ $progress->fellow->name ?? 'Unknown' }}</p>
                                <p class="text-dark-500 text-xs">{{ $progress->fellow->email ?? '' }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <p class="text-white text-sm">
                            {{ Str::limit($progress->curriculumActivity->title ?? '', 40) }}
                            @if($progress->attempt_number > 1)
                                <span class="ml-2 inline-flex items-center gap-1 text-amber-400 text-[9px] uppercase font-bold tracking-wider bg-amber-500/10 px-1.5 py-0.5 rounded align-middle">
                                    🔄 Attempt {{ $progress->attempt_number }}
                                </span>
                            @endif
                        </p>
                        <p class="text-dark-500 text-xs mt-1">{{ $progress->curriculumActivity->type?->label() ?? '' }}</p>
                    </td>
                    <td class="px-6 py-4">
                        <span class="text-dark-300 text-sm">{{ $progress->curriculumActivity->track->name ?? '' }}</span>
                    </td>
                    <td class="px-6 py-4">
                        @php
                            $statusColor = match($progress->status?->value ?? $progress->status ?? '') {
                                'submitted' => 'text-blue-400 bg-blue-500/10',
                                'peer_review' => 'text-amber-400 bg-amber-500/10',
                                'under_review' => 'text-purple-400 bg-purple-500/10',
                                'completed' => 'text-green-400 bg-green-500/10',
                                'rejected' => 'text-red-400 bg-red-500/10',
                                default => 'text-dark-400 bg-dark-700',
                            };
                        @endphp
                        <span class="px-2 py-1 rounded-full text-xs {{ $statusColor }}">
                            {{ $progress->status?->label() ?? ucfirst($progress->status ?? 'N/A') }}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-dark-400 text-sm">
                        {{ $progress->submitted_at ? $progress->submitted_at->diffForHumans() : '—' }}
                    </td>
                    <td class="px-6 py-4">
                        @if($statusFilter === 'reviewed')
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 rounded-full bg-dark-700 flex items-center justify-center text-dark-300 text-xs font-bold">
                                    {{ strtoupper(substr($progress->reviewer->name ?? 'S', 0, 1)) }}
                                </div>
                                <span class="text-white text-sm">{{ $progress->reviewer->name ?? 'System' }}</span>
                            </div>
                        @else
                            @if($progress->peer_rating)
                                <div class="flex items-center gap-1">
                                    @for($i = 1; $i <= 5; $i++)
                                        <span class="text-xs {{ $i <= $progress->peer_rating ? 'text-amber-400' : 'text-dark-600' }}">★</span>
                                    @endfor
                                </div>
                            @else
                                <span class="text-dark-600 text-xs">Pending</span>
                            @endif
                        @endif
                    </td>
                    <td class="px-6 py-4 text-right">
                        <a href="{{ route('admin.curriculum.reviews.show', $progress->id) }}" class="btn-primary text-xs px-3 py-1.5">
                            Review
                        </a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if($pendingReviews->hasPages())
    <div class="mt-4">{{ $pendingReviews->withQueryString()->links() }}</div>
    @endif

    @else
    <div class="card p-12 text-center">
        <div class="text-4xl mb-4">{{ $statusFilter === 'pending' ? '✅' : '🔍' }}</div>
        <h3 class="text-white font-semibold text-lg">{{ $statusFilter === 'pending' ? 'All caught up!' : 'No reviews found' }}</h3>
        <p class="text-dark-400 mt-1">{{ $statusFilter === 'pending' ? 'No submissions pending review.' : 'You have not reviewed any submissions.' }}</p>
    </div>
    @endif
</div>
@endsection
