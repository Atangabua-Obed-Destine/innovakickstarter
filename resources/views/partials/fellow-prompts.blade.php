{{-- The windows of the portal: the welcome (first visit to home), the guide of this page ("?" in the header, or by itself on
     the first visit), the question about WhatsApp, and the day's plan, once a day. Never more than one per page, and never opened or ticked while an admin
     views the account. --}}
@php
    $promptUser = auth()->user();
    $promptRoute = request()->route()?->getName();
    $guide = \App\Support\PageGuides::for($promptRoute);
    $promptTrack = (request()->attributes->get('activeTrack') ?? $promptUser->activeTrack())?->track;
    // A message from the team goes first; the window of the day waits for the next page.
    $waits = session()->has('impersonate_original_id') || app(\App\Services\AnnouncementService::class)->pendingFor($promptUser);
    $opened = $guide && !$waits ? app(\App\Services\FellowPromptService::class)->open($promptUser, $promptRoute, $promptTrack) : null;
    $type = $opened['type'] ?? null;
@endphp
@if($guide)@include('portal.windows.guide', ['auto' => $type === 'guide'])@endif
@if($type === 'welcome')@include('portal.windows.welcome', ['fresh' => $opened['fresh'], 'track' => $promptTrack])@endif
@if($type === 'whatsapp')@include('portal.windows.whatsapp', ['me' => $promptUser])@endif
@if($type === 'today')@include('portal.windows.day')@endif
