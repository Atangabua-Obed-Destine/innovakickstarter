@extends('layouts.app')

@section('title', 'Review update to approved work')

@section('content')
@php
    $maxPoints = (int) ($activity->points ?? 0);
    $rubric = $activity->evaluation_rubric ?: [];
    $oldRubric = (array) ($progress->rubric_scores ?? []);
@endphp
<div class="max-w-5xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.curriculum.reviews') }}" class="text-dark-400 hover:text-white text-sm">← Review queue</a>
        <h1 class="text-2xl font-bold text-white mt-2">✏️ Update to approved work</h1>
        <p class="text-dark-400 text-sm mt-1">
            <strong class="text-white">{{ $update->fellow->name ?? 'Fellow' }}</strong> ·
            {{ $activity->title }} · {{ $activity->track->name ?? '' }}
            · sent {{ $update->submitted_at?->diffForHumans() }}
        </p>
    </div>

    @if(session('error'))
        <div class="card p-4 border border-red-500/40 text-red-300 text-sm">{{ session('error') }}</div>
    @endif

    <div class="card p-5 border border-primary-500/30 text-sm text-dark-300">
        This work was already approved with <strong class="text-white">{{ (int) $update->previous_points }}/{{ $maxPoints }} pts</strong>
        ({{ (int) $update->previous_score }}/100). The fellow sent a better version.
        <ul class="list-disc ml-5 mt-2 space-y-1">
            <li><strong class="text-white">Accept</strong>: the new version replaces the old one. Points and score become the higher of the old and new, so they never go down.</li>
            <li><strong class="text-white">Decline</strong>: nothing changes; the approved version and points stay. Tell the fellow why.</li>
        </ul>
        @if($update->previous_review_notes)
            <p class="mt-3 text-dark-400"><span class="text-dark-500 text-xs uppercase tracking-wider">Earlier feedback:</span><br><span class="whitespace-pre-line">{{ $update->previous_review_notes }}</span></p>
        @endif
    </div>

    <div class="grid lg:grid-cols-2 gap-6">
        <div class="card p-6">
            <h2 class="text-white font-semibold mb-4">🆕 New version</h2>
            @if($update->isPending())
                @include('partials.curriculum.submission', ['submission' => $update, 'activity' => $activity, 'kind' => 'update', 'fileId' => $update->id, 'admin' => true])
            @else
                <p class="text-dark-400 text-sm">This update was {{ $update->status }} {{ $update->reviewed_at?->diffForHumans() }}{{ $update->reviewer ? ' by ' . $update->reviewer->name : '' }}.</p>
            @endif
        </div>
        <div class="card p-6">
            <h2 class="text-white font-semibold mb-4">✅ Approved version (now)</h2>
            @include('partials.curriculum.submission', ['submission' => $progress, 'activity' => $activity, 'kind' => 'progress', 'fileId' => $progress->id, 'admin' => true])
        </div>
    </div>

    @if($activity->reviewer_guide)
    <div class="card p-6" x-data="{ open: false }">
        <button type="button" @click="open = !open" class="w-full flex items-center justify-between text-left">
            <h3 class="text-white font-semibold">Reviewer guide</h3>
            <span class="text-primary-400 text-sm" x-text="open ? 'Hide' : 'Show'"></span>
        </button>
        <p class="text-dark-500 text-xs mt-1">Model answers and what to look for. Fellows never see this; don't paste it into feedback.</p>
        <div x-show="open" x-cloak class="mt-3 text-dark-200 text-sm whitespace-pre-line">{{ $activity->reviewer_guide }}</div>
    </div>
    @endif

    @include('admin.curriculum.reviews._ai_review', ['update' => $update])

    @if($update->isPending())
    <div class="card p-6">
        <h3 class="text-white font-semibold mb-4">Your review</h3>
        <form action="{{ route('admin.curriculum.updates.process', $update) }}" method="POST" class="space-y-5"
              onsubmit="return confirm(event.submitter && event.submitter.value === 'decline' ? 'Decline this update? The approved work stays as it is.' : 'Accept this update? It replaces the approved version; points never go down.')">
            @csrf

            @if(count($rubric) > 0)
            <div class="space-y-3">
                <label class="text-dark-300 text-sm font-medium">Rubric scores (for the new version)</label>
                @foreach($rubric as $i => $criteria)
                @php $v = (int) old('rubric_scores.' . $i, $oldRubric[$i] ?? 70); @endphp
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-dark-400 text-xs">{{ $criteria['criterion'] ?? 'Criterion ' . ($i + 1) }}</span>
                        <span class="text-dark-500 text-xs">{{ $criteria['weight'] ?? 25 }}%</span>
                    </div>
                    <input type="range" name="rubric_scores[{{ $i }}]" min="0" max="100" value="{{ $v }}"
                           class="w-full accent-primary-500" oninput="this.nextElementSibling.textContent = this.value + '/100'">
                    <span class="text-dark-400 text-xs">{{ $v }}/100</span>
                </div>
                @endforeach
            </div>
            @endif

            @if($aiVisible && $aiReview?->isCompleted())
                <button type="button" onclick="applyAiDraft()"
                        class="w-full px-3 py-2 rounded-lg text-sm bg-primary-500/10 text-primary-300 border border-primary-500/30 hover:bg-primary-500/20">
                    🤖 Fill in the AI draft (scores, points, feedback) · AI suggests: {{ $aiReview->decision_label }}
                </button>
            @endif

            <div>
                <label for="points" class="block text-sm font-medium text-dark-300 mb-2">Points for the new version (if you accept)</label>
                <input type="number" name="points" id="points" min="0" max="{{ $maxPoints }}"
                       value="{{ old('points', $maxPoints) }}"
                       class="w-full bg-dark-800 border border-dark-600 rounded-lg px-4 py-2 text-white focus:border-primary-500 @error('points') border-red-500 @enderror">
                @error('points')<p class="text-red-400 text-xs mt-1">{{ $message }}</p>@enderror
                <p class="text-dark-500 text-xs mt-1">Up to {{ $maxPoints }} pts. They keep {{ (int) $update->previous_points }} if you give less. A late penalty on the original still applies.</p>
            </div>

            <div>
                <label for="feedback" class="block text-sm font-medium text-dark-300 mb-2">Feedback (required to decline)</label>
                <textarea name="feedback" id="feedback" rows="4" placeholder="What improved, or what still needs to change…"
                          class="w-full bg-dark-800 border border-dark-600 rounded-lg px-4 py-2 text-white text-sm focus:border-primary-500 @error('feedback') border-red-500 @enderror">{{ old('feedback') }}</textarea>
                @error('feedback')<p class="text-red-400 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-3">
                <button type="submit" name="decision" value="decline"
                        class="w-full px-4 py-2.5 bg-red-500/20 text-red-400 border border-red-500/30 rounded-lg hover:bg-red-500/30 font-medium text-sm">
                    ✕ Decline (keep approved work)
                </button>
                <button type="submit" name="decision" value="accept"
                        class="w-full px-4 py-2.5 bg-green-500/20 text-green-400 border border-green-500/30 rounded-lg hover:bg-green-500/30 font-medium text-sm">
                    ✓ Accept update
                </button>
            </div>
        </form>
    </div>
    @endif
</div>
@if($aiVisible && $aiReview?->isCompleted())
@push('scripts')
<script>
    function applyAiDraft() {
        const scores = @json(collect($aiReview->criteria)->pluck('score')->values());
        scores.forEach((score, i) => {
            const input = document.querySelector(`input[name="rubric_scores[${i}]"]`);
            if (input) { input.value = score; input.dispatchEvent(new Event('input')); }
        });
        const points = document.getElementById('points');
        const suggested = @json($aiReview->suggestedPoints($maxPoints));
        if (points && suggested !== null) { points.value = suggested; }
        const text = document.getElementById('feedback');
        if (text && !text.value.trim()) { text.value = @json($aiReview->feedback_for_fellow ?? ''); }
    }
</script>
@endpush
@endif
@endsection
