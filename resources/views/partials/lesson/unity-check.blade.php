{{-- Game pathway: automatic Unity project check. Expects $progress (submit form) or $result (review display). --}}
@if(isset($result))
    @php $r = $result; @endphp
    @if(!empty($r['pending']))
        <div class="ac-box"><p class="text-dark-300 text-sm">The Unity project check for <span class="text-white">{{ $r['repo'] ?? '' }}</span> is running in the background. Refresh in a minute.</p></div>
    @elseif(empty($r['results']))
        <div class="ac-box"><p class="text-amber-300 text-sm">The Unity project check could not run: {{ $r['error'] ?? 'unknown error' }}. Open the repository yourself to check it.</p></div>
    @else
    <div class="ac-box">
        <p class="text-white text-sm font-medium">Unity project check: <span class="{{ $r['passed'] === $r['total'] ? 'text-green-400' : 'text-amber-300' }}">{{ $r['passed'] }} of {{ $r['total'] }} passed</span></p>
        <p class="text-dark-400 text-xs">Checked {{ \Illuminate\Support\Carbon::parse($r['checked_at'])->diffForHumans() }}:
            <a href="{{ $r['repo'] }}" target="_blank" rel="noopener nofollow" class="text-primary-400 break-all">{{ $r['repo'] }}</a>
            @if(!empty($r['itch'])) · <a href="{{ $r['itch'] }}" target="_blank" rel="noopener nofollow" class="text-primary-400 break-all">play on itch.io</a>@endif
        </p>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach($r['results'] as $c)
                <li class="flex gap-2"><b class="{{ $c['ok'] ? 'text-green-400' : 'text-amber-300' }}">{{ $c['ok'] ? '✓' : '✗' }}</b><span class="text-dark-200"><b class="text-white">{{ $c['name'] }}</b> <span class="{{ $c['ok'] ? 'text-dark-400' : 'text-amber-300' }}">{{ $c['message'] }}</span></span></li>
            @endforeach
        </ul>
    </div>
    @endif
@else
@php $cfg = $progress->curriculumActivity->build_check; @endphp
<section class="box ask-for" id="f-itch" x-data="unityCheck('{{ route('curriculum.unity-check', $progress) }}', '{{ csrf_token() }}', {{ !empty($cfg['itch']) ? 'true' : 'false' }})" :class="result && result.passed === result.total && 'is-ok'">
    <h2>@include('portal.i', ['i' => 'play'])Your Unity project</h2>
    <p class="muted">I look at it the way a studio lead does before opening it: Unity {{ $cfg['unity_version'] ?? '' }} at the root of the repository, your C# scripts, no Library folder, a Unity .gitignore{{ !empty($cfg['credits']) ? ', CREDITS.md' : '' }}{{ !empty($cfg['tests']) ? ', tests and green GitHub Actions' : '' }}{{ !empty($cfg['itch']) ? ', and a game that plays in the browser on itch.io' : '' }}. Check as often as you like.</p>
    @if(!empty($cfg['itch']))
        <label class="lab-l" for="itch_url">Your game on itch.io</label>
        <input class="field" type="url" id="itch_url" name="itch_url" x-model="d.itch_url" required maxlength="300" placeholder="https://your-name.itch.io/your-game">
        @error('itch_url')<p class="tells is-no">{{ $message }}</p>@enderror
    @endif
    <div class="acts"><button type="button" class="b" @click="run()" :disabled="busy" x-text="busy ? 'Checking…' : 'Check my project'"></button></div>
    <p class="tells is-no" x-show="error" x-text="error" x-cloak role="alert"></p>
    <template x-if="result">
        <div class="results" role="status">
            <p><b x-text="result.passed + ' of ' + result.total + ' checks passed'"></b></p>
            <ul class="checks"><template x-for="c in result.results" :key="c.key"><li :class="c.ok ? 'is-ok' : 'is-must'"><i aria-hidden="true"><svg class="i"><use :href="c.ok ? '#i-check' : '#i-x'"/></svg></i><span><b x-text="c.name"></b><small x-text="c.message"></small></span></li></template></ul>
            <p class="faint" x-show="result.passed < result.total">You can still send it: your reviewer sees these results. Fixing them first usually gives more points.</p>
        </div>
    </template>
</section>
<script>
function unityCheck(endpoint, csrf, needsItch) {
    return {
        busy: false, error: '', result: null,
        async run() {
            const repo = this.d.evidence_url, itch = this.d.itch_url;
            if (!repo.trim()) { this.error = 'Paste the link to your GitHub repository first.'; return; }
            if (needsItch && !itch.trim()) { this.error = 'Paste your itch.io game page link first.'; return; }
            this.busy = true; this.error = ''; this.result = null;
            try {
                const res = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ repo, itch }) });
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
<style>.ac-box { padding: .8rem 1rem; border-radius: .75rem; background: var(--panel-2, rgba(255,255,255,.03)); border: 1px solid var(--line, rgba(255,255,255,.08)); }</style>
@endonce
