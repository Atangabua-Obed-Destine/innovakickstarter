{{--
    What a fellow found in a browser lab: lab questions found (with tries and time) and, if they chose
    to attach it, the commands they typed in the lab terminal. Never contains the answers themselves.
    @param array $summary  LabCheckService::summary()
--}}
<div class="space-y-3">
    @if($summary['total'])
        <p class="text-sm font-medium {{ $summary['found'] === $summary['total'] ? 'text-green-400' : 'text-amber-300' }}">
            Lab questions: {{ $summary['found'] }} of {{ $summary['total'] }} found
            @if($summary['points_total'])· {{ $summary['points'] }} / {{ $summary['points_total'] }} pts @endif
            <span class="text-dark-400 font-normal">· {{ $summary['attempts'] }} {{ Str::plural('try', $summary['attempts']) }} in all</span>
        </p>
        <ul class="space-y-1 text-sm">
            @foreach($summary['rows'] as $r)
                <li class="flex gap-2">
                    <b class="{{ $r['found'] ? 'text-green-400' : 'text-dark-500' }}">{{ $r['found'] ? '✓' : '○' }}</b>
                    <span class="text-dark-200">{{ $r['label'] }}
                        <span class="text-dark-500 text-xs">
                            @if($r['found']) found {{ \Illuminate\Support\Carbon::parse($r['found_at'])->format('M j, H:i') }} after {{ $r['attempts'] }} {{ Str::plural('try', $r['attempts']) }}
                            @elseif($r['attempts']) not found yet ({{ $r['attempts'] }} {{ Str::plural('try', $r['attempts']) }})
                            @else not tried @endif
                        </span>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
    @if(!empty($summary['terminal_history']))
        <details class="rounded-lg bg-dark-800 p-3">
            <summary class="cursor-pointer text-sm text-white">Lab terminal history ({{ count($summary['terminal_history']) }} {{ Str::plural('command', count($summary['terminal_history'])) }}, typed by the fellow)</summary>
            <pre class="mt-2 text-xs text-dark-200" style="white-space: pre-wrap; word-break: break-all; max-height: 320px; overflow-y: auto;">@foreach($summary['terminal_history'] as $i => $cmd){{ str_pad((string) ($i + 1), 4, ' ', STR_PAD_LEFT) }}  {{ $cmd }}
@endforeach</pre>
        </details>
    @endif
</div>
