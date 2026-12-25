{{-- Changing my profile. The card on the right is what employers see, and it changes while you type (component "aboutme" in resources/js/portal/me.js). --}}
@extends('layouts.app')

@section('title', 'Change my profile')
@section('crumb', 'Change my profile')
@section('deep', '1')

@php
    $starts = ['immediate' => 'Can start now', '2_weeks' => 'Can start in 2 weeks', '1_month' => 'Can start in 1 month', '3_months' => 'Can start in 3 months'];
    $ideas = ['Excel', 'Typing', 'Internet research', 'Teamwork', 'Writing', 'Public speaking', 'English', 'French', 'Customer service'];
    $bare = fn ($v) => preg_replace('#^https?://(www\.)?#i', '', (string) $v);
    $cfg = ['data' => ['name' => old('name', $user->name) ?? '', 'headline' => old('headline', $user->headline) ?? '', 'bio' => old('bio', $user->bio) ?? '', 'location' => old('location', $user->location) ?? '',
            'github_url' => $bare(old('github_url', $user->github_url)), 'linkedin_url' => $bare(old('linkedin_url', $user->linkedin_url)), 'portfolio_url' => $bare(old('portfolio_url', $user->portfolio_url)),
            'username' => old('username', $user->username) ?? '', 'availability' => array_key_exists((string) old('availability', $user->availability), $starts) ? old('availability', $user->availability) : 'immediate',
            'open_to_opportunities' => (bool) old('open_to_opportunities', $user->open_to_opportunities), 'is_public' => (bool) old('is_public', $user->is_public)],
        'can' => array_values(array_filter((array) old('skills', $can), 'is_string')), 'proved' => $proved, 'ideas' => $ideas, 'photo' => $user->avatar, 'starts' => $starts];
@endphp

@section('content')
<form class="page" action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data" x-data="aboutme({{ Js::from($cfg) }})" @submit="sending = true">
    @csrf @method('PATCH')
    <header class="ph"><div><h1>Change my profile</h1></div></header>
    @if($errors->any())<div class="note note--bad" role="alert">@include('portal.i', ['i' => 'alert'])<div>@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div></div>@endif

    <div class="two two--read edits">
        <div>
            <section class="box ask-for">
                <h2>You</h2>
                <div class="photo"><label class="face who__face" for="f-photo" @dragover.prevent @drop.prevent="pick($event.dataTransfer.files[0])"><img :src="photo" alt="" x-show="photo" x-cloak><span x-show="!photo" x-text="letters"></span></label>
                    <div><input type="file" id="f-photo" name="avatar" class="sr" accept="image/jpeg,image/png,image/webp" x-ref="photo" @change="pick($event.target.files[0])"><div class="acts"><label class="b" for="f-photo">@include('portal.i', ['i' => 'camera'])<span x-text="photo ? 'Another photo' : 'Add a photo'">Add a photo</span></label><button type="button" class="b" x-show="photo" x-cloak @click="drop()">Remove</button></div>
                        <p class="faint small-t">Daylight, no filter, you alone. It is cut to a square.</p><p class="tells is-no" x-show="note" x-cloak x-text="note" role="alert"></p></div>
                    <input type="hidden" name="no_photo" :value="noPhoto ? 1 : 0" value="0"></div>
                <label class="lab-l" for="f-name">Name</label>
                <input id="f-name" class="field" name="name" maxlength="255" required x-model="d.name" autocomplete="name">
                <label class="lab-l" for="f-headline">You in one line</label>
                <input id="f-headline" class="field" name="headline" maxlength="150" x-model="d.headline" placeholder="Computer science student in Bamenda">
                @if($headlines)<div class="chips">@foreach($headlines as $h)<button type="button" class="chip" x-show="d.headline !== {{ Js::from($h) }}" @click="d.headline = {{ Js::from($h) }}">{{ $h }}</button>@endforeach</div>@endif
                <label class="lab-l" for="f-bio">Your story</label>
                <textarea id="f-bio" class="field" name="bio" rows="5" maxlength="2000" x-ref="bio" x-model="d.bio" placeholder="What you study or do, what you built, what you look for."></textarea>
                <div class="chips">@foreach($starters as $word => $text)<button type="button" class="chip" @click="begin({{ Js::from($text) }})">{{ $word }}</button>@endforeach</div>
                <label class="lab-l" for="f-location">Town and country</label>
                <input id="f-location" class="field" name="location" maxlength="255" x-model="d.location" placeholder="Bamenda, Cameroon">
            </section>

            <section class="box ask-for">
                <h2><label for="f-skill">What you can do</label></h2>
                <p class="muted">Press what is true. @if($proved)The first ones come from your own lessons.@endif</p>
                <div class="chips"><template x-for="x in ideas" :key="x"><button type="button" class="chip" :class="can.includes(x) && 'is-on'" :aria-pressed="String(can.includes(x))" @click="toggle(x)" x-text="x"></button></template></div>
                <div class="ask"><input id="f-skill" class="field" maxlength="60" x-model="more" @keydown.enter.prevent="add()" placeholder="Something else"><button type="button" class="b" @click="add()">Add</button></div>
                <template x-for="x in can" :key="x"><input type="hidden" name="skills[]" :value="x"></template><input type="hidden" name="skills[]" value="">
            </section>

            <section class="box ask-for">
                <h2>Your pages</h2>
                @foreach([['github_url', 'GitHub', 'github.com/your-name', 'git'], ['linkedin_url', 'LinkedIn', 'linkedin.com/in/your-name', 'linked']] as [$f, $label, $like, $fn])
                    <label class="lab-l" for="f-{{ $f }}">{{ $label }}</label>
                    <input id="f-{{ $f }}" class="field" name="{{ $f }}" maxlength="255" inputmode="url" autocapitalize="off" autocomplete="off" spellcheck="false" x-model.debounce.300ms="d.{{ $f }}" placeholder="{{ $like }}">
                    <p class="tells" :class="{{ $fn }}()?.ok ? 'is-ok' : 'is-no'" x-show="{{ $fn }}()" x-cloak><span x-text="{{ $fn }}()?.text"></span> <button type="button" class="text-link" x-show="{{ $fn }}()?.fix" @click="d.{{ $f }} = {{ $fn }}().fix" x-text="{{ $fn }}()?.fix"></button></p>
                @endforeach
                <label class="lab-l" for="f-portfolio_url">Your own website</label>
                <input id="f-portfolio_url" class="field" name="portfolio_url" maxlength="255" inputmode="url" autocapitalize="off" x-model="d.portfolio_url" placeholder="Leave it empty if you have none">
                <label class="lab-l" for="f-username">The address of this page</label>
                <div class="addr"><span>{{ preg_replace('#^https?://#', '', route('public.talent.directory')) }}/</span><input id="f-username" class="field" name="username" maxlength="50" pattern="[A-Za-z0-9_\-]{3,50}" autocapitalize="off" spellcheck="false" x-model="d.username"></div>
                <p class="faint small-t" x-show="d.username !== {{ Js::from($user->username ?? '') }}" x-cloak>Links you shared before stop working.</p>
            </section>

            <section class="box ask-for">
                <h2>Work</h2>
                <label class="tick"><input type="hidden" name="is_public" value="0"><input type="checkbox" id="f-is_public" name="is_public" value="1" x-model="d.is_public"><span>Employers can open this page<small>Then everybody with the link can open it, and search engines can find it. When it is off, only you and the team see it.</small></span></label>
                <label class="tick"><input type="hidden" name="open_to_opportunities" value="0"><input type="checkbox" name="open_to_opportunities" value="1" x-model="d.open_to_opportunities"><span>I look for a job or an internship</span></label>
                <div x-show="d.open_to_opportunities"><label class="lab-l" for="f-availability">When can you start?</label><select id="f-availability" class="field" name="availability" x-model="d.availability">@foreach(['immediate' => 'Now', '2_weeks' => 'In 2 weeks', '1_month' => 'In 1 month', '3_months' => 'In 3 months'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
            </section>

            <section class="box ask-for">
                <h2>How we reach you</h2>
                <label class="lab-l" for="f-phone">Phone or WhatsApp</label>
                <input id="f-phone" class="field" type="tel" name="phone" maxlength="20" value="{{ old('phone', $user->phone) }}" autocomplete="tel" @input="dirty = true">
                @error('phone')<p class="tells is-no" role="alert">{{ $message }}</p>@enderror
                <p class="muted" style="margin-top:12px">Only the team sees your number. Your email is {{ $user->email }}: employers with an account see it too when your page is open. <a class="text-link" href="{{ route('help.index') }}">Ask the team</a> if it has to change.</p>
            </section>

            @if($offered)
            <section class="box ask-for" id="f-whatsapp-box" x-data="{ on: {{ old('whatsapp', $chat?->agrees()) ? 'true' : 'false' }} }">
                <h2>News on WhatsApp</h2>
                <label class="tick"><input type="hidden" name="whatsapp" value="0"><input type="checkbox" id="f-whatsapp" name="whatsapp" value="1" x-model="on" @change="dirty = true"><span>Send me my news on WhatsApp<small>I-NNOVA may send me messages about my application, my work, my interviews, my fees, and messages from the team. No advertising, and nothing is sent at night.</small></span></label>
                <div x-show="on" x-cloak><label class="tick"><input type="hidden" name="whatsapp_evening" value="0"><input type="checkbox" name="whatsapp_evening" value="1" @checked(old('whatsapp_evening', $chat?->evening)) @change="dirty = true"><span>Remind me in the evening too<small>Once a day at 19:00, only when something is left on your list.</small></span></label></div>
                @php $ours = \App\Models\WhatsAppState::read('phone')['number'] ?? null; $ourLink = \App\Support\WhatsApp::link($ours); @endphp
                @if($chat?->agrees() && $chat->problem)<div class="note note--warn">@include('portal.i', ['i' => 'alert'])<div><p>WhatsApp could not reach this number, so nothing is sent to it now. Is it the number of your WhatsApp? If not, change it above. If it is right, @if($ourLink)write any message to our number on WhatsApp, <a class="text-link" href="{{ $ourLink }}" target="_blank" rel="noopener noreferrer">{{ $ours }}</a>: then it starts again.@else switch this off and save, then switch it on and save again.@endif</p></div></div>@endif
                <p class="muted" style="margin-top:12px">You can also write STOP in the chat. <a class="text-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">How we use your number</a></p>
            </section>
            @endif
        </div>

        <aside class="only-wide"><div class="preview" aria-hidden="true"><p class="faint small-t">What employers see</p>
            <div class="box who"><div class="who__top"><span class="face who__face"><img :src="photo" alt="" x-show="photo" x-cloak><span x-show="!photo" x-text="letters"></span></span><div><p class="who__n" x-text="d.name || 'Your name'"></p><p class="who__line" x-text="d.headline" x-show="d.headline"></p></div></div>
                <p class="who__bio" x-text="d.bio || 'Your story comes here.'" :class="d.bio || 'faint'"></p>
                <ul class="who__facts"><li x-show="d.location">@include('portal.i', ['i' => 'pin'])<span x-text="d.location"></span></li><li x-show="d.open_to_opportunities">@include('portal.i', ['i' => 'calendar'])<span x-text="start"></span></li><li x-show="git()?.ok">@include('portal.i', ['i' => 'code'])<span class="cut" x-text="git()?.text"></span></li><li x-show="linked()?.ok">@include('portal.i', ['i' => 'link'])<span class="cut" x-text="linked()?.text"></span></li></ul>
                <p class="chips"><template x-for="x in can" :key="x"><span class="chip chip--still" x-text="x"></span></template></p></div></div></aside>
    </div>

    <div class="saver"><p x-text="wrong || (dirty ? 'Not saved yet.' : 'Nothing changed yet.')"></p><a class="b" href="{{ route('profile.show') }}" @click="dirty = false">Cancel</a><button class="b b--main" :disabled="!!wrong || sending">Save Changes</button></div>
</form>
@endsection
