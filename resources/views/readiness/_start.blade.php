{{-- "Start here": what this person does, in order, so nobody is lost. Expects $programme and $member (may be null for admins). --}}
@php
    $isClient = auth()->user()->role === \App\Enums\UserRole::CLIENT;
    $help = trim((string) $programme->setting('help_contact', ''));
    $steps = [];
    if ($isClient) {
        $steps[] = ['🔐', 'Change your temporary password', 'Choose your own password so only you can log in.', route('readiness.password'), 'Change password'];
    }
    if ($member?->role) {
        $steps[] = ['📘', 'Read your lessons in order', "Your role is {$member->role->name}. Each lesson ends with a few questions: answer them to finish the lesson. You can try again as many times as you need.", '#lessons', 'Go to lessons'];
        $steps[] = ['✅', 'Do your checklist in the training zone', 'Each item is a real task to practise on the test (training) setup, never on real customers. Write what you did, add a screenshot when it asks for proof, and send it. A trainer confirms it or sends it back with a note.', '#checklist', 'Go to checklist'];
    }
    if ($member?->is_tester) {
        $steps[] = ['📱', 'Join the app test and do the task of the day', 'Open Testing, open the Play test link with your Google account' . ($member->play_email ? " ({$member->play_email})" : '') . ', accept, and install the app from the Play Store. Keep it installed for the whole test and do each day\'s short task.', route('readiness.testing', $programme), 'Open testing'];
    }
    $steps[] = ['🐞', 'Tell us when something is wrong', 'Use "Report a defect" for a bug, "Request a change" for an idea, and "Report an incident" (plus a phone call) when money, safety or many people are affected. When the fix is ready you are asked to check it again: answer that request.', route('readiness.reports.index', $programme), 'My reports'];
    if ($member?->is_stakeholder) {
        $steps[] = ['🗺️', 'Follow progress', 'Overview shows the whole system, the milestones and live status. Readiness shows the launch conditions and what is still open. You can comment on any report.', route('readiness.overview', $programme), 'Open overview'];
    }
@endphp
<div x-data="{ open: localStorage.getItem('readiness-start-{{ $programme->id }}') !== 'hidden' }">
    <div x-show="open" class="card p-5" style="border-color: rgba(59,130,246,.4)">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <p class="text-white font-semibold text-lg">👋 Start here</p>
                <p class="text-dark-400 text-sm">What to do, in order. Everything you need is on these pages.</p>
            </div>
            <button type="button" class="text-dark-500 hover:text-dark-300 text-xs" @click="open = false; localStorage.setItem('readiness-start-{{ $programme->id }}', 'hidden')">Hide this guide</button>
        </div>
        <ol class="mt-4 space-y-3">
            @foreach($steps as $i => [$icon, $title, $text, $url, $link])
                <li class="flex gap-3">
                    <span class="flex-shrink-0 w-7 h-7 rounded-full bg-primary-500/20 text-primary-300 text-sm font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                    <div>
                        <p class="text-white text-sm font-medium">{{ $icon }} {{ $title }}</p>
                        <p class="text-dark-400 text-sm">{{ $text }} <a href="{{ $url }}" class="text-primary-400 hover:underline whitespace-nowrap">{{ $link }} →</a></p>
                    </div>
                </li>
            @endforeach
        </ol>
        <p class="mt-4 p-3 rounded-lg bg-dark-800 text-sm text-dark-200">🙋 Stuck or unsure? {{ $help !== '' ? 'Contact ' . $help . '.' : 'Ask your trainer or the test lead.' }}</p>
    </div>
    <button x-show="!open" x-cloak type="button" class="text-primary-400 hover:underline text-sm" @click="open = true; localStorage.removeItem('readiness-start-{{ $programme->id }}')">👋 Show the "Start here" guide</button>
</div>
