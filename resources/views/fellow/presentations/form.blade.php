{{-- Adding or changing a presentation: what, when, what you showed, proof (component "shown" in resources/js/portal/me.js). --}}
@extends('layouts.app')

@php
    use App\Models\Presentation as P;
    $editing = $presentation->exists;
    $links = $presentation->links ?? [];
    $slots = ['slides' => ['slides_url', 'Slides', 'paper'], 'recording' => ['recording_url', 'Recording', 'play'], 'repository' => ['repository_url', 'Project', 'code'], 'other' => ['other_url', 'Link', 'link']];
    $cfg = ['links' => collect($slots)->map(fn ($s, $key) => (string) old($s[0], $links[$key] ?? ''))->all(), 'title' => old('title', $presentation->title) ?? '', 'event' => old('event_name', $presentation->event_name) ?? '',
        'summary' => old('summary', $presentation->summary) ?? '', 'old' => array_values($presentation->files ?? []), 'gone' => array_values((array) old('remove_files', []))];
@endphp

@section('title', $editing ? 'Change your presentation' : 'Submit a presentation')
@section('deep', '1')

@section('content')
<form action="{{ $editing ? route('presentations.update', $presentation) : route('presentations.store') }}" method="POST" enctype="multipart/form-data" class="page page--form" x-data="shown({{ Js::from($cfg) }})" @submit="sending = true">
    @csrf @if($editing) @method('PUT') @endif
    <header class="ph"><div><h1>{{ $editing ? 'Change your presentation' : 'Submit a presentation' }}</h1><p>Something you already showed to people. The team looks at it and decides how much it adds to your score.</p></div></header>

    @if($editing && $presentation->status === P::STATUS_CHANGES_REQUESTED && $presentation->review_feedback)
        <div class="note note--warn">@include('portal.i', ['i' => 'back'])<div><p><b>The team asks for one change</b></p><p>{{ $presentation->review_feedback }}</p></div></div>
    @endif
    @if($errors->any())<div class="note note--bad" role="alert">@include('portal.i', ['i' => 'alert'])<div>@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div></div>@endif

    <section class="box ask-for">
        <h2><label for="pr-title">Title</label></h2>
        <input id="pr-title" class="field" name="title" maxlength="200" required x-model="title" placeholder="{{ \App\Support\Portal::demoTitle($track?->slug) }}">
        <fieldset class="kinds"><legend class="lab-l">What kind was it?</legend>
            @foreach(P::KINDS as $value => $label)<label class="chip chip--in"><input type="radio" name="kind" value="{{ $value }}" required @checked(old('kind', $presentation->kind ?? 'project_demo') === $value)>{{ $label }}</label>@endforeach</fieldset>
        @if($tracks->count() > 1)
            <label class="lab-l" for="pr-track">Track</label>
            <select id="pr-track" class="field" name="track_id" required>@foreach($tracks as $t)<option value="{{ $t->id }}" @selected(old('track_id', $defaultTrackId) === $t->id)>{{ $t->name }}</option>@endforeach</select>
        @else<input type="hidden" name="track_id" value="{{ $defaultTrackId ?? $tracks->first()?->id }}">@endif
    </section>

    <section class="box ask-for">
        <h2>When and where</h2>
        <div class="pair"><div><label class="lab-l" for="pr-event">Event</label><input id="pr-event" class="field" name="event_name" maxlength="200" required x-model="event" placeholder="I-NNOVA Presentation Day"></div>
            <div><label class="lab-l" for="pr-date">Date</label><input id="pr-date" class="field" type="date" name="presented_at" required max="{{ now()->toDateString() }}" value="{{ old('presented_at', $presentation->presented_at?->toDateString()) }}"></div>
            <div><label class="lab-l" for="pr-who">Who was there?</label><input id="pr-who" class="field" name="audience" maxlength="200" value="{{ old('audience', $presentation->audience) }}" placeholder="About 40 fellows and 3 mentors"></div>
            <div><label class="lab-l" for="pr-with">Who presented with you?</label><input id="pr-with" class="field" name="co_presenters" maxlength="500" value="{{ old('co_presenters', $presentation->co_presenters) }}" placeholder="Leave it empty if you were alone"></div></div>
    </section>

    <section class="box ask-for">
        <h2><label for="pr-what">What you showed</label></h2>
        <p class="muted">Not sure how to start? Press one of these.</p>
        <div class="chips">@foreach(['It was about', 'I showed', 'People asked'] as $start)<button type="button" class="chip" @click="begin('{{ $start }}')">{{ $start }} ...</button>@endforeach</div>
        <textarea id="pr-what" class="field" name="summary" rows="6" minlength="50" maxlength="5000" required x-ref="what" x-model="summary"></textarea>
        <label class="lab-l" for="pr-learn">What you would do better next time</label>
        <textarea id="pr-learn" class="field" name="learnings" rows="2" maxlength="3000">{{ old('learnings', $presentation->learnings) }}</textarea>
    </section>

    <section class="box ask-for" @paste.window="paste($event)">
        <h2>Proof</h2>
        <p class="muted">One thing is enough: a photo of you presenting, your slides, a recording or the project.</p>
        <label class="dropbox" :class="over && 'is-over'" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; add($event.dataTransfer.files)">
            <input type="file" name="files[]" multiple x-ref="files" class="sr" accept=".pdf,.ppt,.pptx,.key,.odp,.jpg,.jpeg,.png,.webp,.mp4,.mov,.zip" @change="add($event.target.files)">
            @include('portal.i', ['i' => 'plus', 'ic' => 'i--l'])<span><b>Choose files</b><span class="only-mouse"> or drop them here</span><small>5 files at most, 10 MB each</small></span></label>
        <div class="ask"><input class="field" type="url" inputmode="url" x-model="link" @keydown.enter.prevent="keep()" placeholder="Or paste a link" aria-label="A link"><button type="button" class="b" @click="keep()">Add the link</button></div>
        <p class="tells is-no" x-show="note" x-cloak x-text="note"></p>
        <ul class="filelist">
            @foreach($slots as $key => [$name, $label, $icon])
                <li x-show="links.{{ $key }}" x-cloak><i>@include('portal.i', ['i' => $icon])</i><span><b>{{ $label }}</b><small class="cut" x-text="links.{{ $key }}"></small></span><input type="hidden" name="{{ $name }}" :value="links.{{ $key }}"><button type="button" class="icon icon--bare" @click="links.{{ $key }} = ''" aria-label="Remove the link">@include('portal.i', ['i' => 'x'])</button></li>
            @endforeach
            <template x-for="path in old.filter((p) => !gone.includes(p))" :key="path"><li><i>@include('portal.i', ['i' => 'paper'])</i><span><b x-text="path.split('/').pop()"></b><small>Sent before</small></span><button type="button" class="icon icon--bare" @click="gone.push(path)" aria-label="Remove this file">@include('portal.i', ['i' => 'x'])</button></li></template>
            <template x-for="(x, n) in files" :key="x.name + n"><li><template x-if="x.see"><img :src="x.see" alt=""></template><template x-if="!x.see"><i>@include('portal.i', ['i' => 'paper'])</i></template><span><b x-text="x.name"></b><small x-text="x.size"></small></span><button type="button" class="icon icon--bare" @click="drop(n)" :aria-label="'Remove ' + x.name">@include('portal.i', ['i' => 'x'])</button></li></template>
        </ul>
        <template x-for="path in gone" :key="path"><input type="hidden" name="remove_files[]" :value="path"></template>
    </section>

    <div class="saver"><p x-text="missing || 'Everything is there.'">Fill in the parts above.</p><a class="b" href="{{ $editing ? route('presentations.show', $presentation) : route('presentations.index') }}">Cancel</a><button class="b b--main" :disabled="!!missing || sending">{{ $editing ? 'Send it again' : 'Send it to the team' }}</button></div>
</form>
@endsection
