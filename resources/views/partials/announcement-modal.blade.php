{{-- A message from the team: pops up on the next page until the person presses "I've read this" (read receipts for the team).
     Not shown while an admin views the account through "sign in as", so it can't be ticked on the fellow's behalf. --}}
@php
    $pendingMessage = null;
    if (auth()->check() && !session()->has('impersonate_original_id') && !request()->routeIs('admin.*')) {
        $announcementService = app(\App\Services\AnnouncementService::class);
        $pendingMessage = $announcementService->pendingFor(auth()->user());
        if ($pendingMessage) {
            $announcementService->markSeen($pendingMessage);
            $pendingLeft = $announcementService->pendingCount(auth()->user()) - 1;
        }
    }
@endphp
@if($pendingMessage && $pendingMessage->announcement)
    @php
        $am = $pendingMessage->announcement;
        $tone = match ($am->kind) {
            'sanction' => ['ring' => 'border-red-500/60', 'chip' => 'bg-red-500/15 text-red-300', 'label' => 'Important: from the team'],
            'warning' => ['ring' => 'border-amber-500/60', 'chip' => 'bg-amber-500/15 text-amber-300', 'label' => 'Important notice'],
            default => ['ring' => 'border-primary-500/60', 'chip' => 'bg-primary-500/15 text-primary-300', 'label' => 'Message from the team'],
        };
    @endphp
    <div x-data="{
            open: true, busy: false,
            async ack(go) {
                this.busy = true;
                try {
                    const r = await fetch(@js(route('announcements.acknowledge', $pendingMessage)), { method: 'POST', headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ open: go }) });
                    const d = await r.json();
                    if (go && d.url) { window.location = d.url; return; }
                    {{ $pendingLeft > 0 ? 'window.location.reload();' : 'this.open = false;' }}
                } catch (e) { this.busy = false; alert('Could not save. Please check your connection and try again.'); }
            }
         }" x-show="open" class="fixed inset-0 z-[60] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="team-message-title">
        <div class="absolute inset-0 bg-black/75"></div>
        <div class="relative w-full max-w-lg rounded-2xl border {{ $tone['ring'] }} bg-dark-900 p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <span class="inline-block rounded-full px-3 py-1 text-xs font-semibold {{ $tone['chip'] }}">{{ $tone['label'] }}</span>
            <h2 id="team-message-title" class="mt-3 text-xl font-bold text-white">{{ $am->title }}</h2>
            <p class="mt-1 text-xs text-dark-400">{{ $am->sender?->name ? 'From ' . $am->sender->name . ' · ' : '' }}{{ $am->created_at->format('j M Y') }}</p>
            <div class="mt-4 text-dark-100 leading-relaxed whitespace-pre-line">{{ $am->body }}</div>
            <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                @if($am->action_url)
                    <button type="button" class="btn btn-secondary" :disabled="busy" @click="ack(false)">I've read this</button>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="ack(true)">{{ $am->action_label ?: 'Open' }}</button>
                @else
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="ack(false)">I've read this</button>
                @endif
            </div>
            @if($pendingLeft > 0)<p class="mt-3 text-right text-xs text-dark-500">{{ $pendingLeft }} more {{ Str::plural('message', $pendingLeft) }} after this one</p>@endif
        </div>
    </div>
@endif
