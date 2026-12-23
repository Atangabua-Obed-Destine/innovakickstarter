{{-- The next stop on the fellow's road, after sending a lesson or getting it approved. --}}
@if($desk['next'])
    <a class="onward" href="{{ $desk['next']['url'] }}">
        <span class="onward__i">@include('portal.i', ['i' => $desk['next']['kind']['icon'], 'ic' => 'i--l'])</span>
        <span class="onward__t"><small>Next on your road · {{ $desk['next']['kind']['name'] }}</small><b>{{ $desk['next']['title'] }}</b><span>{{ $desk['next']['note'] }}</span></span>
        <span class="onward__go">{{ $desk['next']['cta'] }} @include('portal.i', ['i' => 'arrow'])</span>
    </a>
@endif
