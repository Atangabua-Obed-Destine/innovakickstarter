{{-- The scoreboard of a round. It is loaded again while the round is live (resources/js/portal/rounds.js). --}}
@php
    $cell = fn ($c) => match ($c['state'] ?? 'none') {
        'correct' => ['is-ok', 'check', 'solved'],
        'wrong' => ['is-no', 'x', empty($c['misses']) ? 'not right' : $c['misses'] . ' wrong ' . Str::plural('try', $c['misses'])],
        'pending' => ['is-wait', 'clock', 'sent, judged when the round ends'],
        default => ['', null, 'not sent'],
    };
    $rows = $standings->where('disqualified', false);
@endphp
<div class="box__head"><h2>Scoreboard</h2>
    <div class="tabs-in end" role="tablist">@foreach(['all' => 'All', 'rookie' => 'Rookie', 'open' => 'Open'] as $k => $name)<button type="button" role="tab" :aria-selected="div === '{{ $k }}' ? 'true' : 'false'" @click="div = '{{ $k }}'">{{ $name }}</button>@endforeach</div></div>
@if($rows->isEmpty())
    <div class="empty"><h3>Nobody has points yet</h3><p>The first right answer opens the list. It could be yours.</p></div>
@else
    <div class="ranks">
        <table>
            <thead><tr><th>Place</th><th>Fellow</th><th>Points</th><th>Time</th>@foreach($problems as $p)<th><abbr title="{{ $p->title }}: small, large">{{ $p->letter }}</abbr></th>@endforeach</tr></thead>
            <tbody>
                @foreach($rows as $r)
                    <tr x-show="div === 'all' || div === '{{ $r['division'] }}'" class="{{ $entry && $r['entry']->id === $entry->id ? 'is-me' : '' }}">
                        <td x-text="div === 'all' ? {{ (int) $r['rank'] }} : {{ (int) $r['division_rank'] }}">{{ $r['rank'] }}</td>
                        <td><b>{{ $r['name'] }}</b><small>{{ $r['division'] === 'rookie' ? 'Rookie' : 'Open' }}{{ $r['entry']->verified_at ? ', verified' : '' }}</small></td>
                        <td><b>{{ $r['score'] }}</b></td>
                        <td>{{ $r['score'] ? \App\Services\KickstartService::clock($r['penalty']) : '' }}</td>
                        @foreach($problems as $p)<td class="ranks__c">@foreach($p->testSets as $s)@php [$is, $icon, $says] = $cell($r['cells'][$s->id] ?? []); @endphp<i class="{{ $is }}" data-tip="{{ $p->letter }} {{ Str::lower($s->label()) }}: {{ $says }}">@if($icon)@include('portal.i', ['i' => $icon])@endif</i>@endforeach</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="faint small-t ranks__n">Two squares for each problem: small, then large. {{ $practiceMode ? '' : 'Large inputs are judged when the round ends, so the list can still change. ' }}Time is the last right answer, plus 4 minutes for each wrong small try.</p>
@endif
