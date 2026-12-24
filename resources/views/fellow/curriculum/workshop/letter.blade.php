{{-- The message to the person who asked --}}
<section class="ws__letter box" aria-label="Your {{ $writing }}" x-show="screen === 'step' && writes">
    <div class="ws__bar"><span class="ws__file">@include('portal.i', ['i' => 'mail'])<span x-text="'To ' + who(s.to ?? s.ask?.[0] ?? '{{ array_key_first($workshop['people']) }}').name"></span></span></div>
    <textarea x-ref="letter" :value="writes ? code : ''" @input="wrote($event)" @focus="typing = true" @blur="away()" :readonly="sent" maxlength="3000" placeholder="Write here" aria-label="Your {{ $writing }}"></textarea>
</section>
