{{-- One checklist item with its state and the form to tick it. Expects $row (item, check, done) and $programme. --}}
@php
    $item = $row['item']; $check = $row['check'];
    $input = 'w-full bg-dark-800 border border-dark-600 rounded-lg px-3 py-2 text-white text-sm placeholder-dark-500 focus:border-primary-500';
@endphp
<div class="p-3 rounded-lg bg-dark-800" x-data="{ open: false }">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-white text-sm">{{ $row['done'] ? '✅' : ($check?->status === 'submitted' ? '⏳' : ($check?->status === 'returned' ? '↩️' : '⬜')) }} {{ $item->title }}
                @if($item->is_gate)<span class="badge badge-warning" title="Must be confirmed before sign-off">launch gate</span>@endif
                @if($item->requires_evidence)<span class="text-dark-500 text-xs">· proof needed</span>@endif
            </p>
            @if($item->description)<p class="text-dark-400 text-xs mt-1">{{ $item->description }}</p>@endif
            @if($check?->status === 'submitted')<p class="text-amber-300 text-xs mt-1">Waiting for a trainer to confirm.</p>@endif
            @if($check?->status === 'returned')<p class="text-red-300 text-xs mt-1">Sent back: {{ $check->review_note }}</p>@endif
            @if($row['done'])<p class="text-green-400 text-xs mt-1">Confirmed by {{ $check->reviewer?->name ?? 'a trainer' }} on {{ $check->reviewed_at?->format('j M') }}.</p>@endif
        </div>
        @unless($row['done'])
            <button type="button" class="btn btn-secondary text-xs" @click="open = !open">{{ $check ? 'Update' : 'I did this' }}</button>
        @endunless
    </div>
    @unless($row['done'])
        <form x-show="open" x-cloak method="POST" action="{{ route('readiness.check', [$programme, $item]) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
            @csrf
            <textarea name="note" rows="2" class="{{ $input }}" maxlength="2000" placeholder="What did you do? (e.g. 'Created zone TEST-B and set the night fare')">{{ $check?->note }}</textarea>
            <input type="file" name="evidence" accept="image/*,application/pdf" class="text-dark-300 text-sm" @if($item->requires_evidence && !$check?->evidence_path) required @endif>
            @if($check?->evidence_path)<p class="text-dark-500 text-xs">Proof already attached — add a new file only to replace it.</p>@endif
            <button class="btn btn-primary text-sm">Send to trainer</button>
        </form>
    @endunless
</div>
