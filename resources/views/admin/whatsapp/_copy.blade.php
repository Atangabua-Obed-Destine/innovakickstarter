{{-- One value to copy into Meta. $label, $text --}}
<div class="mt-2" x-data="{ ok: false }">
    <span class="text-dark-400 text-xs">{{ $label }}</span>
    <div class="flex gap-2 mt-1">
        <input type="text" readonly value="{{ $text }}" class="form-input w-full text-sm font-mono" x-ref="t" @focus="$el.select()" aria-label="{{ $label }}">
        <button type="button" class="btn btn-secondary text-sm shrink-0" @click="$refs.t.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.t.value) : Promise.resolve(document.execCommand('copy'))).then(() => { ok = true; setTimeout(() => ok = false, 2500) })" x-text="ok ? 'Copied' : 'Copy'">Copy</button>
    </div>
</div>
