{{--
    Story journey: chapters (milestones) as a path, plus the manager's brief for the current chapter.
    @param \App\Support\TrackExperience $experience
    @param \Illuminate\Support\Collection $milestones
    @param \Illuminate\Support\Collection $progress   fellow progress rows
    @param \App\Models\TrackMilestone|null $activeMilestone
    @param array|null $pathwayInfo   tracks with pathways: chapter numbers on the fellow's route, and the chosen pathway
--}}
@include('partials.track.styles')
@php
    $user = auth()->user();
    $chapters = $milestones->map(function ($m, $i) use ($progress, $user, $activeMilestone) {
        $ids = ($m->curriculumActivities ?? collect())->where('is_required', true)->pluck('id');
        $done = $ids->isNotEmpty() && $progress->whereIn('curriculum_activity_id', $ids)->where('status', \App\Enums\CurriculumStatus::COMPLETED)->count() >= $ids->count();
        return ['milestone' => $m, 'number' => $i + 1, 'done' => $done, 'current' => false];
    });
    // Pathway tracks: the numbers follow the fellow's route (minors have none). Until a pathway is chosen, one
    // step stands for its chapters, so nobody thinks the shared ending comes straight after the core.
    if (!empty($pathwayInfo['chapter_numbers'])) {
        $numbers = $pathwayInfo['chapter_numbers'];
        $steps = collect();
        $last = 0;
        foreach ($chapters as $c) {
            $n = $numbers[$c['milestone']->id] ?? null;
            if (!$pathwayInfo['major'] && $n && $n > $last + 1) {
                $steps->push(['choose' => true, 'size' => $n - $last - 1, 'number' => $n - $last > 2 ? ($last + 1) . '-' . ($n - 1) : $last + 1, 'done' => false, 'current' => false]);
            }
            $last = $n ?? $last;
            $steps->push(['number' => $n ?? '+'] + $c);
        }
        $chapters = $steps;
    }
    // The current chapter is the first one whose required work is not finished.
    $firstOpen = $chapters->search(fn ($c) => !$c['done'] && ($c['milestone']->pathway_role ?? null) !== 'minor');
    if ($firstOpen !== false) {
        $chapters = $chapters->map(fn ($c, $i) => $i === $firstOpen ? ['current' => true] + $c : $c);
    }
    $manager = $experience->manager();
    $current = $chapters->firstWhere('current', true);
    $choosing = !empty($current['choose']);
    $story = $current && !$choosing ? ($current['milestone']->story ?? []) : [];
    $route = $chapters->filter(fn ($c) => ($c['milestone']->pathway_role ?? null) !== 'minor'); // minors are extras
    $allDone = $route->isNotEmpty() && $route->every(fn ($c) => $c['done']);
@endphp
@if($chapters->isNotEmpty())
<div class="card p-6 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="text-white font-semibold text-lg">Your journey{{ $experience->company() ? ' at ' . $experience->company() : '' }}</h3>
            <p class="text-dark-400 text-sm">{{ $route->where('done', true)->count() }} of {{ $route->sum(fn ($c) => $c['size'] ?? 1) }} chapters completed</p>
        </div>
    </div>
    <div class="tx-journey" role="list">
        @foreach($chapters as $c)
            @if(!empty($c['choose']))
                <a href="{{ route('curriculum.pathway') }}" role="listitem" class="tx-step {{ $c['current'] ? 'is-current' : '' }}" title="Choose your pathway">
                    <div class="tx-node">{{ $c['number'] }}</div>
                    <div class="tx-step-label">Your pathway: {{ $c['size'] }} {{ \Illuminate\Support\Str::plural('chapter', $c['size']) }} you choose</div>
                </a>
                @continue
            @endif
            <a href="#milestone-{{ $c['milestone']->id }}" role="listitem"
               class="tx-step {{ $c['done'] ? 'is-done' : '' }} {{ $c['current'] ? 'is-current' : '' }}"
               title="{{ $c['milestone']->story['chapter'] ?? $c['milestone']->title }}">
                <div class="tx-node">{{ $c['done'] ? '✓' : $c['number'] }}</div>
                <div class="tx-step-label">{{ \Illuminate\Support\Str::limit($c['milestone']->title, 34) }}</div>
            </a>
        @endforeach
    </div>

    @if($manager && ($allDone || $choosing || !empty($story['brief'])))
        <div class="tx-brief">
            <div class="flex items-start gap-3">
                <div class="tx-avatar" aria-hidden="true">{{ $manager['initials'] }}</div>
                <div class="min-w-0">
                    <p class="text-white font-semibold text-sm">{{ $manager['name'] }} <span class="text-dark-400 font-normal">· {{ $manager['title'] }}</span></p>
                    @if($allDone)
                        <p class="text-dark-200 mt-2">You've completed every chapter. Thank you for everything you built with the team: your portfolio is ready to show employers. Present your capstone at the next Presentation Day!</p>
                    @elseif($choosing)
                        <p class="text-dark-200 mt-2">You have finished every shared chapter. Well done! Now choose the direction that fits you best: your next chapter opens as soon as you do.</p>
                        <a href="{{ route('curriculum.pathway') }}" class="btn-primary text-sm px-4 py-2 mt-3 inline-block">Choose your pathway →</a>
                    @else
                        <p class="text-primary-300 text-xs font-semibold uppercase tracking-wider mt-1">{{ $story['chapter'] ?? $current['milestone']->title }}</p>
                        <div class="lesson-md mt-2">{{ \App\Support\LessonMarkdown::render($story['brief']) }}</div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
@endif
