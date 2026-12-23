{{-- What the reviewer looks at, as one bar. Press a part to read it; the part this fellow usually loses points on opens first.
     @param array $marking from LessonDeskService::marking()  @param bool $scores show the result instead of the weight --}}
<div class="marking" x-data="{ on: {{ collect($marking)->search(fn ($m) => $m['weak'] !== null) ?: 0 }} }">
    <div class="bar-of" aria-hidden="true">
        @foreach($marking as $i => $m)<i style="flex: {{ max(1, $m['weight']) }}; --k: var(--m{{ $i % 6 + 1 }})" :class="on === {{ $i }} && 'is-on'" @click="on = {{ $i }}"></i>@endforeach
    </div>
    <div class="bar-key">
        @foreach($marking as $i => $m)<button type="button" style="--k: var(--m{{ $i % 6 + 1 }})" :aria-pressed="on === {{ $i }}" @click="on = {{ $i }}"><i></i>{{ $m['name'] }} <span>{{ $m['score'] !== null && $scores ? $m['score'] . '/100' : $m['weight'] . '%' }}</span></button>@endforeach
    </div>
    @foreach($marking as $i => $m)
        <div class="bar-says" x-show="on === {{ $i }}" @if($i) x-cloak @endif>
            @if($m['says'])<p>{{ $m['says'] }}</p>@endif
            @if($m['weak'] !== null)<p class="weak">@include('portal.i', ['i' => 'spark'])<span>You usually get about {{ $m['weak'] }} out of 100 on this part. Give it ten more minutes this time.</span></p>@endif
        </div>
    @endforeach
</div>
