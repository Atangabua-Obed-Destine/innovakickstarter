{{-- "Speak like a pro" on a chapter project: the chapter's key-word check and spoken moment, both needed before submitting.
     Expects $gate (LanguageService::gate) and $settings. --}}
<div class="card p-6" id="speak-gate" style="border-color: {{ $gate['ok'] ? 'rgba(16,185,129,.35)' : 'rgba(245,158,11,.4)' }};">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-white font-semibold text-lg">🎙️ Speak like a pro: Chapter {{ $gate['label'] ?? $gate['chapter'] }}</h3>
            <p class="text-dark-400 text-sm mt-1">Before you submit this chapter project, show you can use the chapter's words and talk about the work like a professional. Do these early: they make your project and your video much easier.</p>
        </div>
        <a href="{{ route('language.index') }}" class="text-primary-400 hover:text-primary-300 text-sm">Your growth →</a>
    </div>
    <div class="grid gap-3 mt-4" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
        @if($gate['has_check'])
            <div class="rounded-lg p-4" style="background: rgba(255,255,255,.03); border: 1px solid {{ $gate['check_passed'] ? 'rgba(16,185,129,.4)' : 'rgba(148,163,184,.2)' }};">
                <p class="text-white font-medium">{{ $gate['check_passed'] ? '✅' : '1️⃣' }} Key-word check</p>
                <p class="text-dark-400 text-sm mt-1">
                    @if($gate['check_passed']) Passed ({{ $gate['best_percent'] }}%).
                    @else 10 questions on this chapter's words. Pass mark {{ $settings['pass_percent'] }}%, retake as often as you need{{ $gate['best_percent'] !== null ? ' (best so far ' . $gate['best_percent'] . '%)' : '' }}.
                    @endif
                </p>
                @unless($gate['check_passed'])<a href="{{ route('language.check', $gate['chapter']) }}" class="btn btn-primary text-sm mt-3">Take the check</a>@endunless
            </div>
        @endif
        @if($gate['moment'])
            <div class="rounded-lg p-4" style="background: rgba(255,255,255,.03); border: 1px solid {{ $gate['spoken'] ? 'rgba(16,185,129,.4)' : 'rgba(148,163,184,.2)' }};">
                <p class="text-white font-medium">{{ $gate['spoken'] ? '✅' : '2️⃣' }} Spoken moment: {{ $gate['moment']['title'] }}</p>
                <p class="text-dark-400 text-sm mt-1">
                    @if($gate['spoken']) Done. Speak it again any time to improve your rating.
                    @else {{ $gate['moment']['situation'] }} About {{ $gate['moment']['seconds'][0] ?? 45 }} to {{ $gate['moment']['seconds'][1] ?? 120 }} seconds, rated by your coach. Any rating counts.
                    @endif
                </p>
                <a href="{{ route('language.moment', $gate['chapter']) }}" class="btn {{ $gate['spoken'] ? 'btn-secondary' : 'btn-primary' }} text-sm mt-3">{{ $gate['spoken'] ? 'Practise again' : '🎙️ Speak it' }}</a>
            </div>
        @endif
    </div>
</div>
