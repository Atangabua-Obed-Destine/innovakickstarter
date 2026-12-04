<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $programme->name }} — results</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1f2937; }
    h1 { font-size: 18px; margin: 0; } h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #d1d5db; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #d1d5db; padding: 4px 5px; text-align: left; vertical-align: top; } th { background: #f3f4f6; }
    .ok { color: #15803d; } .no { color: #b45309; } .muted { color: #6b7280; }
</style>
</head>
<body>
    <p class="muted">{{ $programme->client_name }} · readiness programme · results generated {{ now()->format('j M Y, H:i') }}</p>
    <h1>{{ $programme->name }}</h1>
    <p><b>Overall:</b> <span class="{{ $snapshot['met'] ? 'ok' : 'no' }}">{{ $snapshot['met'] ? 'All exit criteria met' : 'Not all exit criteria met' }}</span></p>

    <h2>Exit criteria</h2>
    <table><tr><th>Criterion</th><th>Result</th><th>Detail</th></tr>
        @foreach($snapshot['criteria'] as $c)<tr><td>{{ $c['label'] }}</td><td class="{{ $c['met'] ? 'ok' : 'no' }}">{{ $c['met'] ? 'Met' : 'Not met' }}</td><td>{{ $c['detail'] }}</td></tr>@endforeach
    </table>

    <h2>Training</h2>
    <table><tr><th>Role</th><th>Ready</th></tr>@foreach($snapshot['roles'] as $r)<tr><td>{{ $r['role'] }}</td><td>{{ $r['ready'] }} / {{ $r['total'] }}</td></tr>@endforeach</table>

    <h2>Google Play closed tests</h2>
    <table><tr><th>App</th><th>Testers through the test</th></tr>@foreach($snapshot['apps'] as $a)<tr><td>{{ $a['app'] }}</td><td>{{ $a['complete'] }} / {{ $a['required'] }} ({{ $a['days'] }} days)</td></tr>@endforeach</table>

    @if(!empty($snapshot['suites']))
        <h2>End-to-end test cases</h2>
        <table><tr><th>Suite</th><th>Passed</th><th>Failing</th><th>Total</th></tr>@foreach($snapshot['suites'] as $s)<tr><td>{{ $s['suite'] }}</td><td>{{ $s['passed'] }}</td><td>{{ $s['failed'] }}</td><td>{{ $s['total'] }}</td></tr>@endforeach</table>
    @endif

    <h2>All reports ({{ $reports->count() }})</h2>
    <table><tr><th>Ref</th><th>Title</th><th>Area</th><th>Severity / priority</th><th>Status</th><th>Resolution / workaround</th></tr>
        @foreach($reports as $r)
            <tr><td>{{ $r->code() }}</td><td>{{ $r->title }}</td><td>{{ $r->area }}</td>
                <td>{{ $r->severity ? \App\Models\Readiness\Report::SEVERITIES[$r->severity] : ($r->priority ? ucfirst($r->priority) : '') }}</td>
                <td>{{ $r->statusLabel() }}</td><td>{{ \Illuminate\Support\Str::limit((string) $r->resolution, 220) }}</td></tr>
        @endforeach
    </table>

    <h2>Signatures</h2>
    @foreach(\App\Models\Readiness\Signoff::PARTIES as $key => $label)
        @php $s = $signoffs->get($key); @endphp
        <p><b>{{ $key === 'client' ? $programme->client_name : 'I-NNOVA' }}:</b>
            @if($s) {{ $s->signer_name }}, {{ $s->signer_title }} — signed {{ $s->signed_at->format('j M Y, H:i') }}. {{ $s->statement }} @if($s->exceptions)<br><i>Exceptions:</i> {{ $s->exceptions }}@endif
            @else <span class="muted">not signed yet</span>@endif
        </p>
    @endforeach
</body>
</html>
