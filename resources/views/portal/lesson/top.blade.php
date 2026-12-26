{{-- Title, state, the one thing to do now, and the way through this lesson. --}}
<header class="les__top">
    <div class="les__h">
        <a class="les__up" href="{{ route('curriculum.index') }}">@include('portal.i', ['i' => 'left']){{ $desk['chapter'] }}<span>Lesson {{ $desk['number'] }} of {{ $desk['of'] }}</span></a>
        <h1>{{ $activity->title }}</h1>
        <div class="les__line">
            <span class="state {{ $desk['class'] }}">@include('portal.i', ['i' => $desk['icon']]){{ $desk['label'] }}</span>
            <span class="kind">@include('portal.i', ['i' => $kind['icon']]){{ $kind['name'] }}</span>
            @if($progress?->catch_up && $state !== 'done')<span class="kind">Added later, optional for you</span>@elseif(!$activity->is_required)<span class="kind">Optional</span>@endif
            <p>{{ $line }}</p>
        </div>
    </div>
    <div class="les__go">@include('portal.lesson.go', ['big' => true])</div>
</header>
@if($state !== 'locked')
    <ol class="way" aria-label="The way through this lesson">
        <template x-for="s in stages" :key="s.key">
            <li :class="'is-' + s.state" :aria-current="s.state === 'now' ? 'step' : null">
                <a :href="s.to || '#status'" @click="visit($event, s.to || '#status')">
                    <i aria-hidden="true"><svg class="i"><use :href="'#i-' + ({ done: 'check', back: 'back' }[s.state] || 'circle')"/></svg></i>
                    <span><b x-text="s.name"></b><small x-text="s.state === 'done' ? 'Done' : (s.note || (s.state === 'now' ? 'You are here' : ''))"></small></span>
                </a>
            </li>
        </template>
    </ol>
@endif
