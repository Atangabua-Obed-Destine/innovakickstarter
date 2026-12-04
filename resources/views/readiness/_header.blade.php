{{-- Programme header with tabs. Expects $programme and $tab. --}}
@php
    $rs = app(\App\Services\Readiness\ReadinessService::class);
    $me = auth()->user();
    $hdrMember = \App\Models\Readiness\Member::where('programme_id', $programme->id)->where('user_id', $me->id)->where('status', 'active')->first();
    $hdrLead = $rs->isLead($me, $programme);
    $tabs = array_filter([
        'overview' => ['🗺️ Overview', route('readiness.overview', $programme)],
        'home' => $hdrMember?->role_id ? ['🎓 My training', route('readiness.home', ['p' => $programme->id])] : null,
        'testing' => ($hdrMember?->is_tester || $hdrMember?->role_id || $hdrLead) ? ['📱 Testing', route('readiness.testing', $programme)] : null,
        'reports' => ['🐞 Reports', route('readiness.reports.index', $programme)],
        'review' => $hdrLead ? ['✅ Confirm checklists', route('readiness.review', $programme)] : null,
        'payments' => ($hdrLead || $hdrMember?->is_finance) ? ['💳 Test payments', route('readiness.payments', $programme)] : null,
        'dashboard' => ($hdrLead || $hdrMember?->is_signatory || $hdrMember?->is_stakeholder) ? ['🚦 Readiness', route('readiness.dashboard', $programme)] : null,
        'signoff' => ($hdrLead || $hdrMember?->is_signatory || $hdrMember?->is_stakeholder) ? ['✍️ Sign-off', route('readiness.signoff', $programme)] : null,
        'admin' => $me->role === \App\Enums\UserRole::ADMIN ? ['⚙️ People & settings', route('admin.readiness.show', $programme)] : null,
    ]);
@endphp
<div class="space-y-3">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-dark-400 text-xs uppercase tracking-wider">{{ $programme->client_name }} · readiness programme</p>
            <h1 class="text-2xl font-bold text-white">{{ $programme->name }}</h1>
        </div>
        @if($programme->launch_target_on)
            <p class="text-dark-400 text-sm">Launch target: <span class="text-white">{{ $programme->launch_target_on->format('D j M Y') }}</span></p>
        @endif
    </div>
    <div class="flex flex-wrap gap-2">
        @foreach($tabs as $key => [$label, $url])
            <a href="{{ $url }}" class="px-3 py-2 rounded-lg text-sm font-medium {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-dark-700 text-dark-300 hover:bg-dark-600' }}">{{ $label }}</a>
        @endforeach
    </div>
    @include('readiness._flash')
</div>
