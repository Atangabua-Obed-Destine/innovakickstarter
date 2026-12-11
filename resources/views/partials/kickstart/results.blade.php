{{--
    Kickstart Rounds results for employers: verified top-3 placings and rounds taken part in.
    @param array $kickstart  from KickstartService::publicResults()
    @param string $style     'portfolio' or 'recruiter'
--}}
@if($kickstart['rounds'] > 0)
    @php $medal = [1 => '🥇', 2 => '🥈', 3 => '🥉']; @endphp
    <div class="{{ $style === 'portfolio' ? 'pf-section' : 'card p-6' }}">
        <h2 class="{{ $style === 'portfolio' ? '' : 'text-lg font-semibold text-white mb-1' }}">🏁 Kickstart Rounds</h2>
        <p class="text-dark-400 text-sm mb-3">Timed, ranked problem-solving rounds, in the style of Google's Code Jam and Kick Start.
            Placings are verified: the fellow explained their solutions to the I-NNOVA team.</p>
        <div class="space-y-2">
            @foreach($kickstart['placings'] as $e)
                <div class="{{ $style === 'portfolio' ? 'pf-item' : 'p-3 bg-dark-800 rounded-lg' }} flex flex-wrap items-center justify-between gap-2">
                    <span class="text-dark-200">{{ $medal[$e->rank] ?? '' }} <span class="text-white">#{{ $e->rank }} in the {{ $e->divisionLabel() }} division</span>
                        · {{ $e->round->title }} <span class="text-dark-500">({{ $e->round->track?->name }}, {{ $e->round->localStart()->format('M Y') }})</span></span>
                    <span class="text-green-400 text-sm">✓ Verified</span>
                </div>
            @endforeach
            <p class="text-dark-300 text-sm">Scored in {{ $kickstart['rounds'] }} ranked {{ \Illuminate\Support\Str::plural('round', $kickstart['rounds']) }}.</p>
        </div>
    </div>
@endif
