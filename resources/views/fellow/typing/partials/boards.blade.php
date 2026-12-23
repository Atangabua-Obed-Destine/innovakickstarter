{{-- This week's boards, one at a time: who improved most, the fastest of your own league, and who won races. --}}
@php
    $mine = $mine ?? 'bronze';
    $lists = [
        'improved' => ['Improved', collect($boards['improved'])->map(fn ($r) => ['name' => $r['name'], 'id' => $r['id'], 'says' => '+' . $r['gain']]), 'Your best this week against where you started. Everybody can win this one.'],
        'fastest' => ['Fastest', collect($boards['fastest'][$mine] ?? [])->map(fn ($r) => ['name' => $r['name'], 'id' => $r['id'], 'says' => $r['wpm']]), 'Words a minute this week in your league, ' . $leagues[$mine]['label'] . '.'],
        'wins' => ['Races', collect($boards['wins'])->map(fn ($r) => ['name' => $r['name'], 'id' => $r['id'], 'says' => $r['wins']]), 'Races won in the arena this week.'],
    ];
@endphp
<section class="box" x-data="{ at: 'improved' }">
    <div class="box__head"><h2>This week</h2></div>
    <div class="box__in">
        <div class="tabs-in tabs-in--even" role="group" aria-label="Boards">@foreach($lists as $k => [$name])<button type="button" :class="at === '{{ $k }}' && 'is-on'" :aria-pressed="at === '{{ $k }}'" @click="at = '{{ $k }}'">{{ $name }}</button>@endforeach</div>
        @foreach($lists as $k => [$name, $rows, $says])
            <div x-show="at === '{{ $k }}'" @if($k !== 'improved') x-cloak @endif>
                <p class="faint small-t">{{ $says }}</p>
                @if($rows->isEmpty())<p class="muted small-t">Nobody yet this week. Be the first.</p>
                @else<ol class="board">@foreach($rows as $i => $r)<li class="{{ $r['id'] === auth()->id() ? 'is-me' : '' }}"><i>{{ $i + 1 }}</i><span>{{ $r['id'] === auth()->id() ? 'You' : $r['name'] }}</span><b>{{ $r['says'] }}</b></li>@endforeach</ol>@endif
            </div>
        @endforeach
    </div>
</section>
