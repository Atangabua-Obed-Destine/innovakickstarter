{{-- Backend projects: check a deployed API against the activity's contract. Expects $progress (submit form) or $result (review display). --}}
@if(isset($result))
    @php $r = $result; @endphp
    @if(!empty($r['pending']))
        <div class="ac-box"><p class="text-dark-300 text-sm">API contract check for <span class="text-white">{{ $r['base'] ?? '' }}</span> is running in the background. Refresh in a minute.</p></div>
    @elseif(empty($r['results']))
        <div class="ac-box"><p class="text-amber-300 text-sm">The API contract check could not run: {{ $r['error'] ?? 'unknown error' }} ({{ $r['base'] ?? '' }}). Open the API yourself to check it.</p></div>
    @else
    <div class="ac-box">
        <p class="text-white text-sm font-medium">API contract check: <span class="{{ $r['passed'] === $r['total'] ? 'text-green-400' : 'text-amber-300' }}">{{ $r['passed'] }} of {{ $r['total'] }} passed</span></p>
        <p class="text-dark-400 text-xs">Checked {{ \Illuminate\Support\Carbon::parse($r['checked_at'])->diffForHumans() }} against <a href="{{ $r['base'] }}" target="_blank" rel="noopener nofollow" class="text-primary-400">{{ $r['base'] }}</a></p>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach($r['results'] as $c)
                <li class="flex gap-2"><b class="{{ $c['ok'] ? 'text-green-400' : 'text-amber-300' }}">{{ $c['ok'] ? '✓' : '✗' }}</b><span class="text-dark-200"><b class="text-white">{{ $c['name'] }}</b> <span class="text-dark-500 font-mono text-xs">{{ $c['request'] ?? '' }}{{ isset($c['status']) ? ' → ' . $c['status'] : '' }}</span>@unless($c['ok']) <span class="text-amber-300">{{ $c['message'] }}</span>@endunless</span></li>
            @endforeach
        </ul>
    </div>
    @endif
@else
<section class="box ask-for" id="f-api" x-data="apiContract('{{ route('curriculum.contract-check', $progress) }}', '{{ csrf_token() }}')" :class="d.api_base_url && 'is-ok'">
    <h2><label for="api_base_url">@include('portal.i', ['i' => 'cloud'])Address of your API</label></h2>
    <p class="muted">I call your live API and compare its answers with the contract of this project: {{ count($progress->curriculumActivity->api_contract['checks'] ?? []) }} checks. Any language is fine. Check as often as you like; it runs once more when you send.</p>
    <div class="ask"><input class="field" type="url" id="api_base_url" name="api_base_url" x-model="d.api_base_url" required maxlength="300" placeholder="https://your-api.example.com"><button type="button" class="b" @click="run()" :disabled="busy || !d.api_base_url" x-text="busy ? (waiting > 10 ? 'Waking it… ' + waiting + ' s' : 'Checking…') : 'Check my API'"></button></div>
    @error('api_base_url')<p class="tells is-no">{{ $message }}</p>@enderror
    <p class="tells is-no" x-show="error" x-text="error" x-cloak role="alert"></p>
    <template x-if="result">
        <div class="results" role="status">
            <p><b x-text="result.passed + ' of ' + result.total + ' checks passed'"></b></p>
            <ul class="checks"><template x-for="(c, i) in result.results" :key="i"><li :class="c.ok ? 'is-ok' : 'is-must'"><i aria-hidden="true"><svg class="i"><use :href="c.ok ? '#i-check' : '#i-x'"/></svg></i><span><b x-text="c.name"></b> <code x-text="(c.request || '') + (c.status ? ' → ' + c.status : '')"></code><small x-show="!c.ok" x-text="c.message"></small></span></li></template></ul>
            <p class="faint" x-show="result.passed < result.total">You can still send it: your reviewer sees these results. Fixing them first usually gives more points.</p>
        </div>
    </template>
</section>
<script>
function apiContract(endpoint, csrf) {
    return {
        busy: false, error: '', result: null, waiting: 0, pollUrl: null,
        async run() {
            this.busy = true; this.error = ''; this.result = null;
            try {
                const res = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ url: this.d.api_base_url }) });
                let d = await res.json().catch(() => ({}));
                if (!res.ok || !d.ok) { this.error = d.error || (res.status === 429 ? 'Too many checks in a minute. Wait a moment.' : 'Could not run the check right now.'); this.busy = false; return; }
                // The check runs in the background: a sleeping free host can take about a minute to wake.
                const started = Date.now();
                while (d.pending && Date.now() - started < 8 * 60 * 1000) {
                    this.waiting = Math.round((Date.now() - started) / 1000);
                    await new Promise(r => setTimeout(r, 3000));
                    d = await (await fetch(d.poll || this.pollUrl, { headers: { 'Accept': 'application/json' } })).json().catch(() => d);
                    if (d.poll) this.pollUrl = d.poll;
                }
                if (d.pending) { this.error = 'The check is taking very long. Try again later.'; }
                else if (d.ok) { this.result = d; } else { this.error = d.error || 'The check could not run.'; }
            } catch (e) { this.error = 'No connection. Try again.'; }
            this.busy = false; this.waiting = 0;
        },
    };
}
</script>
@endif
@once
<style>.ac-box { padding: .8rem 1rem; border-radius: .75rem; background: var(--panel-2, rgba(255,255,255,.03)); border: 1px solid var(--line, rgba(255,255,255,.08)); }</style>
@endonce
