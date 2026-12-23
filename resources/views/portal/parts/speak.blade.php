{{--
    The round record button, what was heard, and sending it. Inside a component from resources/js/portal/speak.js.
    @param string $hint   one sentence under the button
    @param string $go     what the send button does, for example send()
    @param string $button what the send button says (an Alpine expression)
    @param string|null $size rec--s for the small button
--}}
<div class="speakin">
    <div class="speakin__r" x-show="mode === 'voice'">
        <button type="button" class="rec {{ $size ?? '' }}" :class="recording && 'is-on'" :style="ring" @click="recording ? stop() : start()" :disabled="busy" :aria-label="recording ? 'Stop recording' : 'Start recording'"><span x-show="!recording">@include('portal.i', ['i' => 'mic'])</span><span x-show="recording" x-cloak>@include('portal.i', ['i' => 'stop'])</span></button>
        <div>
            <b x-text="recording ? `Recording, ${fmt(elapsed)}. Press again when you are done.` : (busy ? status : (transcript ? 'Send it, or say it again' : 'Press and speak'))">Press and speak</b>
            @isset($live)<small x-show="recording" x-cloak x-text="{{ $live }}"></small>@endisset
            <small @isset($live) x-show="!recording" @endisset>{{ $hint }}</small>
            <button type="button" class="text-link" x-show="!recording && !busy && !transcript" @click="type()">I can't speak now: let me type</button>
        </div>
    </div>
    <p class="tells is-no" x-show="micNote" x-cloak>@include('portal.i', ['i' => 'info'])<span x-text="micNote"></span></p>
    <div class="speakin__t" x-show="transcript !== '' || mode === 'typed'" x-cloak>
        <label class="faint" for="said" x-text="mode === 'typed' ? 'Write it the way you would say it.' : 'What you said. Correct only words we heard wrong.'"></label>
        <textarea id="said" class="field" x-model="transcript" rows="5" maxlength="4000" :disabled="busy"></textarea>
        <div class="acts">
            <button type="button" class="b b--main b--l" @click="{{ $go }}" :disabled="busy || transcript.trim().length < 40" x-text="busy ? status : {{ $button }}"></button>
            <button type="button" class="text-link" x-show="mode === 'typed' && !busy" @click="speak()">Use the microphone</button>
            <span class="faint" x-show="transcript !== '' && transcript.trim().length < 40">Two or three full sentences, please.</span>
        </div>
    </div>
    <p class="tells is-no" x-show="error" x-cloak role="alert">@include('portal.i', ['i' => 'alert'])<span x-text="error"></span></p>
</div>
