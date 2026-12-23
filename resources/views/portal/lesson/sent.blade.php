{{-- What the fellow sent, an update that waits for review, and earlier versions. --}}
<section class="box sent" id="my-submission">
    <details {{ $state === 'done' && !$pendingUpdate ? '' : 'open' }}>
        <summary>@include('portal.i', ['i' => 'send'])<b>What you submitted{{ $state === 'done' ? ' (approved version)' : '' }}</b>
            <span class="faint">{{ $progress->submitted_at?->format('j M, H:i') }}{{ ($progress->attempt_number ?? 1) > 1 ? ' · try ' . $progress->attempt_number : '' }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
        <div class="sent__in">@include('partials.curriculum.submission', ['submission' => $progress, 'kind' => 'progress', 'fileId' => $progress->id])</div>
    </details>
    @if($pendingUpdate)
        <details open>
            <summary>@include('portal.i', ['i' => 'eye'])<b>Your update</b><span class="faint">{{ $pendingUpdate->submitted_at->format('j M, H:i') }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
            <div class="sent__in">@include('partials.curriculum.submission', ['submission' => $pendingUpdate, 'kind' => 'update', 'fileId' => $pendingUpdate->id])</div>
        </details>
    @endif
    @foreach($updates->where('status', '!=', 'pending') as $u)
        <details>
            <summary>@include('portal.i', ['i' => $u->status === 'accepted' ? 'check' : 'x'])<b>{{ $u->status === 'accepted' ? 'Update accepted' : 'Update not accepted' }}</b><span class="faint">{{ $u->submitted_at->format('j M') }}{{ $u->status === 'accepted' ? ' · ' . (int) $u->previous_points . ' → ' . $u->points_awarded . ' points' : '' }}</span>@include('portal.i', ['i' => 'down', 'ic' => 'fold'])</summary>
            <div class="sent__in">
                @if($u->review_notes)<div class="says-it">{!! nl2br(e($u->review_notes)) !!}</div>@endif
                @if($u->status === 'accepted')
                    @php $before = new \App\Models\CurriculumSubmissionUpdate(['evidence' => $u->previous_evidence ?? [], 'submission_notes' => $u->previous_notes]); @endphp
                    <p class="faint">The version it replaced:</p>
                    @include('partials.curriculum.submission', ['submission' => $before, 'kind' => 'update', 'fileId' => $u->id, 'previous' => true])
                @else
                    @include('partials.curriculum.submission', ['submission' => $u, 'kind' => 'update', 'fileId' => $u->id])
                @endif
            </div>
        </details>
    @endforeach
</section>
