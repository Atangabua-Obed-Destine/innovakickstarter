<form method="POST" action="{{ route('admin.whatsapp.phone') }}" class="space-y-3">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="try">
    <div class="max-w-xs"><label for="wa-mine" class="text-dark-200 font-medium">Your own WhatsApp number</label><input id="wa-mine" type="tel" name="phone" maxlength="20" required value="{{ old('phone', $me->phone) }}" class="form-input w-full mt-1" placeholder="6 77 12 34 56">@error('phone')<p class="text-red-400 text-xs mt-1">{{ $message }}</p>@enderror</div>
    <label class="flex items-start gap-2 text-dark-300"><input type="checkbox" name="agree" value="1" class="mt-1 accent-primary-500" @checked(session()->hasOldInput('phone') ? old('agree') : ($mine?->agrees() ?? true))><span>Also tell me on WhatsApp when a fellow asks for help and nobody has answered after {{ config('whatsapp.wait') }} minutes.</span></label>
    <button class="btn {{ $me->phone ? 'btn-secondary' : 'btn-primary' }} text-sm">Save my number</button>
</form>
@if(\App\Services\WhatsApp\Setup::phoneOf($me))
    <form method="POST" action="{{ route('admin.whatsapp.example') }}">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="try"><button class="btn btn-primary text-sm" name="kind" value="{{ collect($texts)->firstWhere('ok', true)['kind'] ?? 'work_approved' }}">Send me an example</button></form>
@endif
@if(!$arrived && $example?->status === 'failed')
    <p class="text-red-300">The last example did not arrive. {{ $example->why() }}</p>
@elseif(!$arrived && $example?->status === 'sent')
    <p class="text-dark-300">Is it on your phone, but not green here? Then Meta does not report to us. In step 7, save the app secret again, switch on the field "messages" and press Connect again. In step 8, check that the app is really published.</p>
@endif
<ul class="space-y-1">
    <li class="{{ $arrived ? 'text-green-400' : 'text-dark-400' }}">{{ $arrived ? '✓ An example arrived on a phone of the team.' : '○ The example has to arrive on your phone. Then load this page again.' }}</li>
    <li class="{{ $answered ? 'text-green-400' : 'text-dark-400' }}">{{ $answered ? '✓ An answer from the phone arrived here.' : '○ Answer it on your phone, for example "Hello". It has to appear on the Support page.' }}</li>
</ul>
@if($mode === 'off')
    <form method="POST" action="{{ route('admin.whatsapp.mode') }}">@csrf<input type="hidden" name="tab" value="setup"><input type="hidden" name="at" value="try"><button class="btn btn-secondary text-sm" name="mode" value="test">Start the test</button><p class="text-dark-400 mt-2">In the test the platform also sends real notices, but only to people of the team. Fellows see nothing.</p></form>
@endif
