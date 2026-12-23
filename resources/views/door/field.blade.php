{{-- One labelled box. $name, $label; optional: type, value, hint, placeholder, autocomplete, required, optional, mode (inputmode), max, class, area (rows).
     The error line is always there, so the script can fill it without moving anything else. --}}
@php
    $type = $type ?? 'text'; $id = $id ?? 'f-' . $name; $bad = $errors->first($name);
    $tied = trim(($bad ? "{$id}-e " : '') . (!empty($hint) ? "{$id}-h" : ''));
    $rest = collect(['autocomplete' => $autocomplete ?? null, 'inputmode' => $mode ?? null, 'placeholder' => $placeholder ?? null, 'maxlength' => $max ?? null])->filter()->map(fn ($v, $k) => $k . '="' . e($v) . '"')->implode(' ');
    $common = 'id="' . $id . '" name="' . $name . '"' . (!empty($required) ? ' required' : '') . ' ' . $rest . ($tied ? ' aria-describedby="' . $tied . '"' : '') . ($bad ? ' aria-invalid="true"' : '');
@endphp
<div class="field {{ $class ?? '' }}">
    <label for="{{ $id }}">{{ $label }}@if(!empty($optional)) <small>optional</small>@endif</label>
    @isset($area)
        <textarea {!! $common !!} rows="{{ $area }}">{{ $value ?? '' }}</textarea>
    @else
        <div class="field__in">
            <input type="{{ $type }}" {!! $common !!} value="{{ $type === 'password' ? '' : ($value ?? '') }}"@if($type === 'email') autocapitalize="none" spellcheck="false"@endif>
            @if($type === 'password')<button type="button" class="field__eye" data-eye="{{ $id }}" aria-pressed="false">Show</button>@endif
        </div>
    @endisset
    @if(!empty($hint))<p class="hint" id="{{ $id }}-h">{!! $hint !!}</p>@endif
    <p class="err" id="{{ $id }}-e" data-err="{{ $name }}" role="alert" @if(!$bad) hidden @endif>{{ $bad }}</p>
</div>
