{{-- A pod: a small team in one track. What each one did this week, and applause; no ranking. --}}
@extends('layouts.app')

@section('title', $pod->isNamed() ? $pod->display_name : 'Your pod')

@php $first = fn ($u) => explode(' ', trim($u->name))[0]; $lead = $members->firstWhere('lead', true); @endphp

@section('content')
<div class="page" @if($isLead) x-data @endif>
    <header class="ph"><div class="podh">@if($pod->emoji)<span class="podh__e" style="--c:{{ $pod->color ?: '#3b7ad9' }}" aria-hidden="true">{{ $pod->emoji }}</span>@endif<div><h1>{{ $pod->name ?: 'Your pod' }}</h1><p>{{ $pod->description ?: 'A small team in ' . $track->name . '. You learn side by side and help each other through.' }}</p></div></div>
        @if($isLead)<div class="ph__go"><button type="button" class="b {{ $pod->name ? '' : 'b--main' }}" @click="$refs.win.showModal()">@include('portal.i', ['i' => 'pencil']){{ $pod->name ? 'Change' : 'Give your pod a name' }}</button></div>@endif</header>
    @if($errors->any())<div class="note note--bad" role="alert">@include('portal.i', ['i' => 'alert'])<div>@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div></div>@endif

    <div class="tcards">
        @foreach($members as $m)
            @php $u = $m['user']; @endphp
            <section class="box tcard">
                <div class="tcard__top"><span class="face face--xl" aria-hidden="true">@include('portal.face', ['me' => $u])</span><div><h2>{{ $u->name }}</h2><p class="faint small-t">{{ $m['me'] ? 'You, ' : '' }}{{ $m['level'] }}{{ $m['lead'] ? ', leads the pod' : '' }}</p></div>@if($u->hasOpenPage() && !$m['me'])<a class="b b--s" href="{{ route('public.profile.show', $u) }}">Profile</a>@endif</div>
                <div class="week" aria-label="This week">@foreach($m['week'] as $d)<div class="{{ $d['did'] ? 'did' : '' }} {{ $d['now'] ? 'now' : '' }}" data-tip="{{ $d['long'] }}: {{ $d['did'] ? 'active' : ($d['later'] ? 'to come' : 'nothing yet') }}"><i>@include('portal.i', ['i' => 'check'])</i>{{ $d['name'] }}</div>@endforeach</div>
                <p class="muted">{{ $m['lessons'] ? $m['lessons'] . ' ' . Str::plural('lesson', $m['lessons']) . ' approved this week.' : 'No lesson approved yet this week.' }}</p>
                @if($e = $m['last'])@php $said = $e->said(); @endphp<div class="lastly"><p><span class="muted">Last: {{ $said['did'] }}</span> <b>{{ $said['what'] }}</b> <span class="faint">{{ $e->created_at->diffForHumans() }}</span></p>@if(!$m['me'])<button type="button" class="clap" data-clap="{{ route('community.kudos', $e) }}" aria-pressed="{{ $e->given_kudos ? 'true' : 'false' }}" aria-label="Give kudos to {{ $first($u) }}"><span aria-hidden="true">👏</span><b>{{ $e->kudos_count ?: '' }}</b></button>@endif</div>@endif
            </section>
        @endforeach
    </div>

    @if($isLead)
        <dialog class="win" x-ref="win" aria-labelledby="pod-t" style="width:480px" x-init="@if($errors->any()) $el.showModal() @endif">
            <div class="box__head"><h2 id="pod-t">Your pod</h2><button type="button" class="end" @click="$refs.win.close()" aria-label="Close">@include('portal.i', ['i' => 'x'])</button></div>
            <form action="{{ route('mentorship-pod.branding') }}" method="POST" class="box__in podf" x-data="{ e: {{ Js::from(old('emoji', $pod->emoji) ?: '🚀') }}, c: {{ Js::from(old('color', $pod->color) ?: '#3b7ad9') }} }">@csrf @method('PATCH')
                <label class="lab-l" for="pod-n">Name</label><input id="pod-n" class="field" name="name" required maxlength="50" value="{{ old('name', $pod->name) }}" placeholder="Night Builders">
                <fieldset class="kinds"><legend class="lab-l">Picture</legend>@foreach(array_unique(array_filter(['🚀', '🔥', '🦁', '🌱', '⚡', '🛠️', '🎯', '🌍', $pod->emoji])) as $x)<label class="chip chip--in"><input type="radio" name="emoji" value="{{ $x }}" x-model="e">{{ $x }}</label>@endforeach</fieldset>
                <fieldset class="kinds podf__c"><legend class="lab-l">Colour</legend>@foreach(array_unique(array_filter(['#3b7ad9', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#ec4899', $pod->color ? strtolower($pod->color) : null])) as $x)<label style="--c:{{ $x }}"><input type="radio" name="color" value="{{ $x }}" x-model="c" aria-label="{{ $x }}"><i></i></label>@endforeach</fieldset>
                <label class="lab-l" for="pod-d">What you promise each other</label><textarea id="pod-d" class="field" name="description" rows="3" maxlength="500" placeholder="We answer each other the same day.">{{ old('description', $pod->description) }}</textarea>
                <div class="acts"><button class="b b--main">Save</button><button type="button" class="b" @click="$refs.win.close()">Cancel</button></div>
            </form></dialog>
    @endif
</div>
@endsection
