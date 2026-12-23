{{-- The face of a classmate from CurriculumPageService::person(): photo or initials. --}}
@if($f['photo'] ?? null)<img src="{{ $f['photo'] }}" alt="" loading="lazy">@else{{ $f['initials'] }}@endif
