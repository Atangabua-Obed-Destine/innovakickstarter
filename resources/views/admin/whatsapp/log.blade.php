{{-- What was sent, and why something was not. --}}
@php
    $kinds = collect(\App\Services\WhatsApp\Texts::ALL)->map(fn ($t) => \App\Services\WhatsApp\Texts::GROUPS[$t[0]]['title'])->all() + ['reply' => 'Answer of the team', 'thanks' => 'Automatic answer', 'stopped' => 'Automatic answer', 'started' => 'Automatic answer'];
    $whoNot = collect([$people['stopped'] ? $people['stopped'] . ' stopped' : null, $people['nophone'] ? $people['nophone'] . ' without a mobile number' : null, $people['problem'] ? $people['problem'] . ' cannot be reached' : null])->filter()->join(', ');
    $boxes = [
        ['Sent in 30 days', $counts['sent'], $counts['failed'] ? $counts['failed'] . ' did not go' : null],
        ['Arrived', $counts['arrived'], $counts['opened'] ? $counts['opened'] . ' were read' : null],
        ['Not needed', $counts['seen'], 'Read in the portal first'],
        ['Fellows who said yes', $people['yes'] . ' of ' . $people['open'], $whoNot ?: null],
    ];
@endphp
<div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    @foreach($boxes as [$l, $n, $more])
        <div class="card p-4"><p class="text-dark-400 text-xs">{{ $l }}</p><p class="text-white text-2xl font-semibold mt-1 tabular-nums">{{ $n }}</p>@if($more)<p class="text-dark-400 text-xs mt-1">{{ $more }}</p>@endif</div>
    @endforeach
</div>
<div class="card divide-y divide-dark-700">
    @forelse($log as $m)
        @php $text = $m->body ?? (isset(\App\Services\WhatsApp\Texts::ALL[$m->kind]) ? \App\Services\WhatsApp\Texts::render($m->kind, $m->values['words'] ?? []) : ''); @endphp
        <div class="p-4 flex flex-wrap sm:flex-nowrap gap-x-4 gap-y-1 text-sm">
            <p class="text-dark-400 text-xs sm:w-24 shrink-0 pt-0.5">{{ ($m->sent_at ?? $m->created_at)->timezone(config('whatsapp.timezone'))->format('j M, H:i') }}</p>
            <div class="min-w-0 flex-1 basis-full sm:basis-auto">
                <p class="text-white">{{ $m->direction === 'in' ? 'From' : 'To' }} {{ $m->contact?->label() ?? 'somebody who was deleted' }}<span class="text-dark-400"> · {{ $m->direction === 'in' ? 'Wrote to us' : (str_starts_with((string) $m->key, 'try:') ? 'Example' : ($kinds[$m->kind] ?? $m->kind)) }}{{ $m->sender && $m->kind === 'reply' ? ' (' . $m->sender->name . ')' : '' }}</span></p>
                <p class="text-dark-300 break-words">{{ \Illuminate\Support\Str::limit($text, 220) }}</p>
                @if($m->reason || $m->error)<p class="{{ $m->status === 'failed' ? 'text-red-300' : 'text-dark-400' }} text-xs mt-0.5">{{ $m->why() }}</p>@endif
            </div>
            <span class="shrink-0 text-xs font-semibold pt-0.5 {{ ['delivered' => 'text-green-400', 'read' => 'text-green-400', 'failed' => 'text-red-300', 'received' => 'text-amber-300'][$m->status] ?? 'text-dark-400' }}">{{ $m->stateLabel() }}</span>
        </div>
    @empty
        <p class="p-8 text-center text-dark-400">Nothing was sent yet.</p>
    @endforelse
</div>
{{ $log->links() }}
