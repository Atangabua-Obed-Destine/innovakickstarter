{{-- "Your news on WhatsApp?": asked once on the first page. It stays until there is an answer; both answers are fine and can be changed in the profile. --}}
@php $wrong = $errors->getBag('whatsapp')->first('phone'); @endphp
<dialog class="win guide" id="ask-whatsapp" data-auto data-stay aria-labelledby="ask-whatsapp-t">
    <div class="guide__top"><span class="face-kick" aria-hidden="true">@include('landing.kick', ['id' => 'ask-wa'])</span><h2 id="ask-whatsapp-t" tabindex="-1" @if(!$wrong) autofocus @endif>Do you want your news on WhatsApp?</h2></div>
    <ul>
        <li><i>@include('portal.i', ['i' => 'check'])</i><div><b>What you get</b><p>Messages from I-NNOVA about your application, your work, your interviews, your fees, and messages from the team.</p></div></li>
        <li><i>@include('portal.i', ['i' => 'x'])</i><div><b>What you do not get</b><p>No advertising, and nothing you have already read here. We send nothing between {{ config('whatsapp.quiet_from') }}:00 and {{ config('whatsapp.quiet_to') }}:00.</p></div></li>
        <li><i>@include('portal.i', ['i' => 'stop'])</i><div><b>You can stop at any time</b><p>Write STOP in the chat, or switch it off in your profile. <a class="text-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">How we use your number</a></p></div></li>
    </ul>
    <form method="POST" action="{{ route('portal.whatsapp') }}">@csrf
        <label class="lab-l" for="wa-phone">Your WhatsApp number</label>
        <input id="wa-phone" class="field" type="tel" name="phone" maxlength="20" value="{{ old('phone', $me->phone) }}" autocomplete="tel" placeholder="6 77 12 34 56" @if($wrong) aria-invalid="true" aria-describedby="wa-wrong" autofocus @endif>
        @if($wrong)<p class="tells is-no" id="wa-wrong" role="alert">{{ $wrong }}</p>@endif
        <label class="tick"><input type="checkbox" name="evening" value="1" @checked(old('evening'))><span>Remind me in the evening too<small>Once a day at 19:00, only when something is left on your list.</small></span></label>
        {{-- "Yes" stands first in the code, so the Enter key in the number field means yes; on the screen it stands on the right. --}}
        <footer class="is-turned"><button class="b b--main" name="answer" value="yes">Yes, send them</button><button class="b" name="answer" value="no" formnovalidate>No, thank you</button></footer>
    </form>
</dialog>
