{{-- What people wrote to our WhatsApp number, with our answers. Free writing is possible for 24 hours after their last message (a rule of WhatsApp). --}}
<div x-show="tab === 'whatsapp'" x-cloak class="space-y-3" x-init="if (location.hash.startsWith('#chat-')) $nextTick(() => document.getElementById(location.hash.slice(1))?.scrollIntoView({ block: 'center' }))">
    <p class="text-dark-400 text-sm">What people wrote to our WhatsApp number. You can answer for 24 hours after their last message; that is a rule of WhatsApp. After that, write to them in the portal.</p>
    @forelse($chats as $c)
        @php $first = $c->user ? \App\Services\Bubble\Bubble::first($c->user->name) : ($c->name ?: 'them'); $until = $c->openUntil(); $last = $c->messages->where('direction', 'in')->first()?->id; $kept = (int) old('chat') === $c->id ? (string) old('text') : ''; @endphp
        <div class="card p-5 {{ $c->open ? 'border border-amber-500/30' : '' }}" id="chat-{{ $c->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-white font-semibold">@if($c->user && $c->user->hasRole('fellow'))<a class="hover:underline" href="{{ route('admin.fellows.show', $c->user) }}">{{ $c->label() }}</a>@else{{ $c->label() }}@endif <span class="text-dark-500 text-sm font-normal">{{ ctype_digit((string) $c->wrote_from) ? 'wrote from +' . $c->wrote_from : ($c->wrote_from ? 'WhatsApp does not show the number' : ($c->number ? '+' . $c->number : '')) }}</span></p>
                <span class="text-xs font-semibold {{ $c->open ? 'text-amber-300' : 'text-green-400' }}">{{ $c->open ? 'Waits for an answer' : 'Answered' }}</span>
            </div>
            <ol class="mt-3 space-y-2">
                @foreach($c->messages->reverse() as $m)
                    <li class="flex {{ $m->direction === 'in' ? '' : 'justify-end' }}">
                        <div class="max-w-xl rounded-lg px-3 py-2 text-sm {{ $m->direction === 'in' ? 'bg-dark-700 text-dark-100' : 'bg-green-500/10 text-dark-200' }}">
                            <p class="whitespace-pre-line break-words">{{ $m->body }}</p>
                            <p class="text-dark-500 text-xs mt-1">{{ $m->direction === 'in' ? $first : ($m->sender?->name ?? 'By itself') }}, {{ ($m->sent_at ?? $m->created_at)->timezone(config('whatsapp.timezone'))->format('j M, H:i') }}@if($m->direction === 'out') · {{ $m->stateLabel() }}@endif</p>
                            @if($m->error)<p class="text-red-300 text-xs mt-1">{{ $m->error }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
            @if($until)
                <form method="POST" action="{{ route('admin.whatsapp.answer', $c) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="upto" value="{{ $last }}">
                    <textarea name="text" rows="2" class="{{ $input }}" minlength="2" maxlength="3000" required placeholder="Your answer to {{ $first }}" aria-label="Your answer to {{ $first }}">{{ $kept }}</textarea>
                    <div class="flex flex-wrap items-center gap-3"><button class="btn-primary text-sm">Send on WhatsApp</button><span class="text-dark-500 text-xs">Possible until {{ $until }}</span></div>
                </form>
            @else
                <p class="text-dark-400 text-sm mt-3">The 24 hours are over. @if($c->user && $c->user->hasRole('fellow'))<a class="text-primary-400 hover:underline" href="{{ route('admin.fellows.show', $c->user) }}">Write to {{ $first }} in the portal</a>@elseif($c->number)<a class="text-primary-400 hover:underline" href="https://wa.me/{{ $c->number }}" target="_blank" rel="noopener noreferrer">Write from your own WhatsApp</a>@endif</p>
                @if($kept !== '')<p class="text-dark-400 text-sm mt-2">Your answer was not sent. Copy it from here:</p><p class="whitespace-pre-line break-words rounded-lg bg-dark-800 px-3 py-2 mt-1 text-sm text-dark-100 select-all">{{ $kept }}</p>@endif
            @endif
            @if($c->open || $c->gets)
                <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1">
                    @if($c->open)<form method="POST" action="{{ route('admin.whatsapp.done', $c) }}">@csrf<input type="hidden" name="upto" value="{{ $last }}"><button class="text-dark-400 hover:text-white text-sm underline">No answer needed</button></form>@endif
                    @if($c->gets)<form method="POST" action="{{ route('admin.whatsapp.stop', $c) }}" onsubmit="return confirm('Stop our notices for this phone? Only the person can switch them on again.')">@csrf<button class="text-dark-400 hover:text-white text-sm underline">They want no more notices</button></form>@endif
                </div>
            @endif
        </div>
    @empty
        <div class="card p-8 text-center text-dark-400">Nobody has written on WhatsApp yet.</div>
    @endforelse
</div>
