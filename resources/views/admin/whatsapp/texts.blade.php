{{-- Every text, as it looks on the phone, with its switch and what Meta said. One form for the switches; the example buttons belong to the small form at the end. --}}
@php $dear = collect($texts)->contains('dear', true) || $payMore; $mayTry = \App\Services\WhatsApp\Setup::phoneOf($me) && \App\Services\WhatsApp\Meta::hasKeys(); @endphp
<p class="text-dark-300 text-sm">These are all the notices the platform sends by itself. A notice waits {{ config('whatsapp.wait') }} minutes: when the person reads the news in the portal before that, nothing is sent. Nothing is sent between {{ config('whatsapp.quiet_from') }}:00 and {{ config('whatsapp.quiet_to') }}:00. Somebody who writes to us gets a short automatic answer at once, also at night.</p>
<form method="POST" action="{{ route('admin.whatsapp.switches') }}" class="space-y-5">@csrf<input type="hidden" name="tab" value="texts">
    @foreach(\App\Services\WhatsApp\Texts::GROUPS as $g => $group)
        <section class="card p-5" aria-labelledby="g-{{ $g }}">
            <label class="flex items-start gap-3 cursor-pointer"><input type="checkbox" name="on[]" value="{{ $g }}" class="mt-1.5 w-4 h-4 accent-primary-500" @checked($switches[$g])><span><b id="g-{{ $g }}" class="text-white">{{ $group['title'] }}</b><span class="block text-dark-400 text-sm">{{ $group['about'] }}</span></span></label>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                @foreach(collect($texts)->where('group', $g) as $t)
                    <figure class="min-w-0">
                        {{-- the colours of a WhatsApp chat --}}
                        <div class="rounded-lg overflow-hidden text-sm" style="background: #1f2c33; color: #e9edef">
                            <p class="px-3 pt-2.5 break-words">{{ $t['example'] }}</p>
                            <p class="px-3 pt-1 pb-2.5 text-xs" style="color: #8d9ba3">{{ \App\Services\WhatsApp\Texts::FOOTER }}</p>
                            <p class="py-2 text-center" style="color: #53bdeb; border-top: 1px solid rgba(255, 255, 255, .1)">{{ $t['button'] }}</p>
                        </div>
                        <figcaption class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1.5 text-xs">
                            <span class="{{ $t['ok'] ? 'text-green-400' : ($t['status'] && !in_array($t['status'], ['PENDING', 'IN_APPEAL'], true) ? 'text-amber-300' : 'text-dark-400') }}">{{ $t['label'] }}{{ $t['reason'] ? ': ' . $t['reason'] : '' }}</span>
                            @if($mayTry)<button class="text-primary-400 hover:underline ml-auto" form="wa-example" name="kind" value="{{ $t['kind'] }}">Send it to me</button>@endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endforeach
    @if($dear)
        <label class="card p-5 flex items-start gap-3 cursor-pointer"><input type="checkbox" name="pay_more" value="1" class="mt-1.5 w-4 h-4 accent-primary-500" @checked($payMore)><span><b class="text-white">Also send texts that Meta counts as advertising</b><span class="block text-dark-400 text-sm">Meta decides this. Such a message costs several times more, so without this tick those texts are not sent.</span></span></label>
    @endif
    <button class="btn btn-primary">Save</button>
</form>
<form id="wa-example" method="POST" action="{{ route('admin.whatsapp.example') }}">@csrf<input type="hidden" name="tab" value="texts"></form>
