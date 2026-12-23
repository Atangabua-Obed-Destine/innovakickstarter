{{-- A thin strip that follows you once the title is out of sight: where you are, help, the lab, and what to do now. --}}
@if($opened)
<div class="strip" x-show="away" x-cloak x-transition.opacity.duration.200ms>
    <div class="wrap strip__in">
        <b class="strip__t only-wide">{{ $activity->title }}</b>
        @if($allKeys)<span class="strip__n"><span class="meter is-seen" :style="'--v:' + pct + '%'"><i></i></span><span x-text="count + ' of ' + cfg.keys.length"></span></span>@endif
        <span class="strip__b">
            <button type="button" class="b b--s" @click="$dispatch('mentor-open')">@include('portal.i', ['i' => 'help'])<span class="only-wide">Ask {{ $mentor['short'] }}</span></button>
            @if($realLab)
                <button type="button" class="b b--s only-wide" @click="side(!split)" x-text="split ? 'Lab under the steps' : 'Lab beside the steps'"></button>
                <button type="button" class="b b--s only-phone" @click="hopLab()" x-text="inLab ? 'Steps' : 'Lab'"></button>
            @endif
            @include('portal.lesson.go', ['big' => false])
        </span>
    </div>
</div>
@endif
