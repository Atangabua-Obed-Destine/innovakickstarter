{{-- One step of the guide: $key, $title. The words are in steps/{key}. Open when it is the next one, or the one just worked on. --}}
@php $done = $steps[$key]; $here = $open === $key; $no = array_search($key, array_keys($steps), true) + 1;
    // The platform knows by itself that these are done: then there is nothing to tick.
    $sure = ['app' => filled(config('whatsapp.phone_number_id')), 'number' => filled(config('whatsapp.phone_number_id')), 'published' => $answered][$key] ?? false; @endphp
<details id="{{ $key }}" class="card scroll-mt-24 {{ $next === $key ? 'border border-primary-500/50' : '' }}" @if($here) open @endif>
    <summary class="flex items-center gap-3 p-4 cursor-pointer select-none">
        <span class="w-7 h-7 shrink-0 rounded-full flex items-center justify-center text-sm font-semibold {{ $done ? 'bg-green-500/15 text-green-400' : ($next === $key ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300') }}">@if($done)<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.500 4.500 4.500L19 7.500"/></svg>@else{{ $no }}@endif</span>
        <span class="font-semibold {{ $done ? 'text-dark-300' : 'text-white' }}">{{ $title }}</span>
        <span class="ml-auto text-dark-400 text-xs">{{ $done ? 'Done' : ($next === $key ? 'Do this now' : '') }}</span>
    </summary>
    <div class="px-4 pb-5 sm:pl-14 space-y-4 text-dark-200 text-sm leading-relaxed">
        @if(session('error') && session('wa_at') === $key)<div class="rounded-lg border border-red-500/30 bg-red-500/10 text-red-300 p-3" role="alert">{{ session('error') }}</div>@endif
        @include("admin.whatsapp.steps.{$key}")
        @if(!$sure && in_array($key, \App\Services\WhatsApp\Setup::TICKS, true))
            <form method="POST" action="{{ route('admin.whatsapp.tick') }}">@csrf<input type="hidden" name="step" value="{{ $key }}"><input type="hidden" name="done" value="{{ $done ? 0 : 1 }}">
                <button class="{{ $done ? 'text-dark-400 hover:text-white underline text-sm' : 'btn btn-primary text-sm' }}">{{ $done ? 'Not done after all' : 'I have done this' }}</button></form>
        @endif
    </div>
</details>
