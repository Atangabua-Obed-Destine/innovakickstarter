{{--
    What a fellow submitted: link, written work, files, video, API check, lab, notes and AI use.
    @param \App\Models\FellowCurriculumProgress|\App\Models\CurriculumSubmissionUpdate $submission
    @param \App\Models\TrackCurriculumActivity $activity
    @param string $kind      'progress' or 'update' (for file links)
    @param string $fileId    id of the progress or update the files belong to
    @param bool   $previous  files come from the update's previous (replaced) version
    @param bool   $admin     links go through the admin route
    @param bool   $peer      a classmate looks at it: no lab history, and what was said about AI stays between the fellow and the team
--}}
@php
    $previous = $previous ?? false;
    $admin = $admin ?? false;
    $peer = $peer ?? false;
    $files = array_values((array) $submission->evidence_files);
    $fileUrl = fn ($i) => route($admin ? 'admin.curriculum.evidence.file' : 'curriculum.evidence.file', [$kind, $fileId, $i]) . ($previous ? '?previous=1' : '');
    $ai = $submission->ai_assistance;
    $contract = $submission->evidence['contract'] ?? null;
    $unity = $submission->evidence['unity'] ?? null;
    $lab = $submission->evidence['lab'] ?? null;
    $measured = $submission->evidence['portal'] ?? null;
    $nothing = !$submission->evidence_url && empty($submission->evidence['live_url']) && !$submission->evidence_text && !$files && !$submission->show_tell_video && !$contract && !$unity && !$measured;
@endphp
<div class="space-y-4 text-sm">
    @if($submission->evidence_url && ($admin || !isset($submission->evidence['interview']))) {{-- the team's page about the interview is not for the fellow --}}
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Link</p>
            <a href="{{ $submission->evidence_url }}" target="_blank" rel="noopener nofollow" class="text-primary-400 hover:text-primary-300 break-all">{{ $submission->evidence_url }}</a>
        </div>
    @endif

    @if($live = $submission->evidence['live_url'] ?? null)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Opens the result</p>
            <a href="{{ $live }}" target="_blank" rel="noopener nofollow" class="text-primary-400 hover:text-primary-300 break-all">{{ $live }}</a>
        </div>
    @endif

    @if($submission->show_tell_video)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Show &amp; Tell video</p>
            <div style="max-width: 520px;">@include('partials.lesson.show-tell-video', ['video' => $submission->show_tell_video, 'reviewer' => $admin])</div>
        </div>
    @endif

    @if($unity)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Unity project</p>
            @include('partials.lesson.unity-check', ['result' => $unity])
        </div>
    @endif

    @if($contract)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">API contract</p>
            @include('partials.lesson.api-contract', ['result' => $contract])
        </div>
    @endif

    @if($measured)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Measured by the portal</p>
            @include('partials.lesson.portal-results', ['results' => $measured])
        </div>
    @endif

    @php $answers = $submission->evidence['answers'] ?? []; $written = $answers ? ($submission->evidence['own_text'] ?? null) : $submission->evidence_text; @endphp
    @if($answers)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Answers</p>
            @include('partials.curriculum.answers', ['answers' => $answers])
        </div>
    @endif

    @if($written)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">{{ $answers ? 'Added in their own words' : 'Written work' }}</p>
            <div class="bg-dark-800 rounded-lg p-4 text-dark-200 max-h-96 overflow-y-auto">{!! nl2br(e($written)) !!}</div>
        </div>
    @endif

    @if($files)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Files</p>
            <div class="flex flex-wrap gap-2">
                @foreach($files as $i => $file)
                    <a href="{{ $fileUrl($i) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 bg-dark-800 hover:bg-dark-700 rounded-lg px-3 py-2 text-primary-400">
                        {{ \Illuminate\Support\Str::limit(basename($file), 40) }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if(!empty($lab['terminal_history']) && !$admin && !$peer)
        <p class="text-dark-400">Your lab terminal history ({{ count($lab['terminal_history']) }} {{ \Illuminate\Support\Str::plural('command', count($lab['terminal_history'])) }}) was attached.</p>
    @endif

    @if($submission->reflection)
        <div>
            <p class="text-dark-500 text-xs font-medium mb-1">Reflection</p>
            <div class="bg-dark-800 rounded-lg p-4 text-dark-300 italic">{!! nl2br(e($submission->reflection)) !!}</div>
        </div>
    @endif

    @if($nothing)
        <p class="text-dark-500 italic">No link, text or files in this submission{{ $activity->requiresInterviewSession() ? ' (it was completed with the mock interview)' : '' }}.</p>
    @endif

    @unless($peer)
    <p class="text-dark-500 text-xs pt-2 border-t border-dark-700">
        AI tools:
        @if($ai === null) not asked (submitted before the question existed)
        @elseif($ai['used'] ?? false) used · {{ $ai['how'] }}
        @else not used
        @endif
    </p>
    @endunless
</div>
