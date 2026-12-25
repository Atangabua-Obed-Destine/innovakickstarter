{{-- One box for a key. $k (name of the setting), $row (its state), $hint --}}
@php $wrong = $errors->first("values.{$k}"); @endphp
<div>
    <label for="k-{{ $k }}" class="text-dark-200 text-sm font-medium">{{ $row['label'] }}</label>
    @if(!empty($row['secret']))
        <input id="k-{{ $k }}" type="password" name="values[{{ $k }}]" value="" autocomplete="new-password" spellcheck="false" class="form-input w-full mt-1 font-mono text-sm" placeholder="{{ $row['is_set'] ? 'Saved: ' . $row['masked'] : $hint }}" @if($wrong) aria-invalid="true" @endif>
    @else
        <input id="k-{{ $k }}" type="text" name="values[{{ $k }}]" value="{{ old("values.{$k}", $row['value']) }}" inputmode="numeric" autocomplete="off" spellcheck="false" class="form-input w-full mt-1 font-mono text-sm" placeholder="{{ $hint }}" @if($wrong) aria-invalid="true" @endif>
    @endif
    @if($wrong)<p class="text-red-400 text-xs mt-1">{{ $wrong }}</p>@endif
</div>
