{{-- What happened yesterday and what it means (TodayService::yesterday). @param array $yesterday --}}
@php $bad = $yesterday['away'] || $yesterday['missed'] || $yesterday['streak_lost']; @endphp
<div class="rounded-xl border p-4 text-sm {{ $bad ? 'border-amber-500/30 bg-amber-500/10' : 'border-primary-500/30 bg-primary-500/10' }}" role="status">
    @if($yesterday['away'])
        <p class="text-amber-200 font-semibold">Yesterday you didn't open your list.</p>
    @elseif($yesterday['missed'])
        <p class="text-amber-200 font-semibold">Yesterday: {{ $yesterday['done'] }} of {{ $yesterday['total'] }} done.</p>
        <p class="text-dark-200 mt-1">Missed: {{ implode(', ', $yesterday['missed']) }}.</p>
    @endif
    @if($yesterday['streak_lost'])
        <p class="text-dark-100 {{ $yesterday['away'] || $yesterday['missed'] ? 'mt-2' : '' }}">🔥 Your practice streak of {{ $yesterday['streak_lost'] }} {{ Str::plural('day', $yesterday['streak_lost']) }} ended. Get one practice answer right today to start a new one.</p>
    @elseif($yesterday['streak_at_risk'])
        <p class="text-dark-100 {{ $yesterday['away'] || $yesterday['missed'] ? 'mt-2' : '' }}">🔥 Your {{ $yesterday['streak_at_risk'] }}-day practice streak ends tonight unless you get one practice answer right today.</p>
    @endif
    @if($yesterday['bar'])
        <p class="text-dark-200 mt-2">📏 {{ $yesterday['bar'] }}</p>
    @endif
</div>
