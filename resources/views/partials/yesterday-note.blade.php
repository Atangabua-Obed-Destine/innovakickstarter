{{-- What happened yesterday and what it means (TodayService::yesterday). @param array $yesterday --}}
@php $bad = $yesterday['away'] || $yesterday['missed'] || $yesterday['streak_lost']; @endphp
<div class="note {{ $bad ? 'note--warn' : 'note--info' }} {{ ($in ?? false) ? 'note--in' : '' }}" role="status">@include('portal.i', ['i' => $yesterday['away'] || $yesterday['missed'] ? 'back' : 'flame'])<div>
    @if($yesterday['away'])
        <p><b>Yesterday you didn't open your list.</b></p>
    @elseif($yesterday['missed'])
        <p><b>Yesterday: {{ $yesterday['done'] }} of {{ $yesterday['total'] }} done.</b> Missed: {{ implode(', ', $yesterday['missed']) }}.</p>
    @endif
    @if($yesterday['streak_lost'])
        <p>Your practice streak of {{ $yesterday['streak_lost'] }} {{ Str::plural('day', $yesterday['streak_lost']) }} ended. Get one practice answer right today to start a new one.</p>
    @elseif($yesterday['streak_at_risk'])
        <p>Your {{ $yesterday['streak_at_risk'] }}-day practice streak ends tonight unless you get one practice answer right today.</p>
    @endif
    @if($yesterday['bar'])<p>{{ $yesterday['bar'] }}</p>@endif
</div></div>
