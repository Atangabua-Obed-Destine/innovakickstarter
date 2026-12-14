{{-- Game pathway: automatic Unity project check. Expects $progress (submit form) or $result (review display). --}}
@if(isset($result))
    @php $r = $result; @endphp
    @if(!empty($r['pending']))
        <div class="ac-box"><p class="text-dark-300 text-sm">🎮 The Unity project check for <span class="text-white">{{ $r['repo'] ?? '' }}</span> is running in the background. Refresh in a minute.</p></div>
    @elseif(empty($r['results']))
        <div class="ac-box"><p class="text-amber-300 text-sm">🎮 The Unity project check could not run: {{ $r['error'] ?? 'unknown error' }}. Open the repository yourself to check it.</p></div>
    @else
    <div class="ac-box">
        <p class="text-white text-sm font-medium">🎮 Unity project check: <span class="{{ $r['passed'] === $r['total'] ? 'text-green-400' : 'text-amber-300' }}">{{ $r['passed'] }} of {{ $r['total'] }} passed</span></p>
        <p class="text-dark-400 text-xs">Checked {{ \Illuminate\Support\Carbon::parse($r['checked_at'])->diffForHumans() }}:
            <a href="{{ $r['repo'] }}" target="_blank" rel="noopener nofollow" class="text-primary-400 break-all">{{ $r['repo'] }}</a>
            @if(!empty($r['itch'])) · <a href="{{ $r['itch'] }}" target="_blank" rel="noopener nofollow" class="text-primary-400 break-all">play on itch.io</a>@endif
        </p>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach($r['results'] as $c)
                <li class="flex gap-2"><span>{{ $c['ok'] ? '✅' : '❌' }}</span><span class="text-dark-200"><b class="text-white">{{ $c['name'] }}</b> <span class="{{ $c['ok'] ? 'text-dark-400' : 'text-amber-300' }}">{{ $c['message'] }}</span></span></li>
            @endforeach
        </ul>
    </div>
    @endif
@else
@php $cfg = $progress->curriculumActivity->build_check; $last = $progress->evidence['unity'] ?? []; @endphp
<div class="card p-6" x-data="unityCheck('{{ route('curriculum.unity-check', $progress) }}', '{{ csrf_token() }}', @js(old('itch_url', $last['itch'] ?? '')), {{ !empty($cfg['itch']) ? 'true' : 'false' }})">
    <h3 class="text-white font-semibold mb-1">🎮 Your Unity project</h3>
    <p class="text-dark-400 text-sm mb-3">
        Put the link of your <b class="text-white">public GitHub repository</b> in the Link box above.
        IKS checks it the way a studio lead would before opening it: Unity {{ $cfg['unity_version'] ?? '' }} project at the root, your C# scripts, no Library/ folder committed, a Unity .gitignore{{ !empty($cfg['credits']) ? ', CREDITS.md' : '' }}{{ !empty($cfg['tests']) ? ', a test project and green GitHub Actions' : '' }}{{ !empty($cfg['itch']) ? ', and a game that plays in the browser on itch.io' : '' }}.
        Check as often as you like; it runs once more when you submit.
    </p>
    @if(!empty($cfg['itch']))
        <label class="block text-dark-300 text-sm mb-1" for="itch_url">itch.io game page <span class="text-red-400">*</span></label>
        <input type="url" id="itch_url" name="itch_url" x-model="itch" required maxlength="300" placeholder="https://your-name.itch.io/your-game"
               class="w-full bg-dark-800 border border-dark-600 rounded-lg px-4 py-2.5 text-white placeholder-dark-500 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 mb-3">
        @error('itch_url')<p class="text-red-400 text-xs -mt-2 mb-3">{{ $message }}</p>@enderror
    @endif
    <button type="button" class="btn-secondary" @click="run()" :disabled="busy" x-text="busy ? 'Checking...' : 'Check my project'"></button>
    <p class="text-amber-300 text-sm mt-2" x-show="error" x-text="error" x-cloak></p>
    <template x-if="result">
        <div class="ac-box mt-3">
            <p class="text-sm font-medium" :class="result.passed === result.total ? 'text-green-400' : 'text-amber-300'" x-text="result.passed + ' of ' + result.total + ' checks passed' + (result.passed === result.total ? ' 🎉' : '')"></p>
            <ul class="mt-2 space-y-1 text-sm">
                <template x-for="c in result.results" :key="c.key">
                    <li class="flex gap-2"><span x-text="c.ok ? '✅' : '❌'"></span><span class="text-dark-200"><b class="text-white" x-text="c.name"></b> <span :class="c.ok ? 'text-dark-400' : 'text-amber-300'" x-text="c.message"></span></span></li>
                </template>
            </ul>
            <p class="text-dark-500 text-xs mt-2" x-show="result.passed < result.total">You can still submit: your reviewer sees these results. Fixing them first usually earns more points.</p>
        </div>
    </template>
</div>
<script>
function unityCheck(endpoint, csrf, initialItch, needsItch) {
    return {
        itch: initialItch, busy: false, error: '', result: null,
        async run() {
            const repo = (document.querySelector('[name=evidence_url]') || {}).value || '';
            if (!repo.trim()) { this.error = 'Paste your GitHub repository link in the Link box first.'; return; }
            if (needsItch && !this.itch.trim()) { this.error = 'Paste your itch.io game page link first.'; return; }
            this.busy = true; this.error = ''; this.result = null;
            try {
                const res = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ repo: repo, itch: this.itch }) });
                const d = await res.json().catch(() => ({}));
                if (res.status === 429) { this.error = 'Too many checks in a minute. Wait a moment.'; }
                else if (!res.ok || !d.ok) { this.error = d.error || 'Could not run the check right now.'; }
                else { this.result = d; }
            } catch (e) { this.error = 'No connection. Try again.'; }
            this.busy = false;
        },
    };
}
</script>
@endif
@once
<style>.ac-box { padding: .8rem 1rem; border-radius: .75rem; background: rgba(255,255,255,.03); border: 1px solid rgba(255,255,255,.08); }</style>
@endonce
