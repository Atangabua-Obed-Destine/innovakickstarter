{{-- The five steps of an application. $now: type, details, contact, goals or profile. --}}
@php $road = ['type' => ['You', '#1b5fb4'], 'details' => ['Internship', '#0ea5e9'], 'contact' => ['Contact', '#ff9a4d'], 'goals' => ['Goals', '#10b981'], 'profile' => ['Track', '#f59e0b']]; $at = array_search($now, array_keys($road), true); @endphp
<ol class="road" data-road aria-label="Steps of your application">
    @foreach($road as $key => [$name, $c])
        <li class="{{ $loop->index < $at ? 'is-done' : ($loop->index === $at ? 'is-now' : '') }}" style="--s:{{ $c }}" @if($loop->index === $at) aria-current="step" @endif><i></i><span>{{ $name }}</span></li>
    @endforeach
</ol>
