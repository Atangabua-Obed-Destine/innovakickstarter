{{-- Kick rises behind the colour line on top of a card, as on the landing page. --}}
<div class="perch" data-in style="--wait:.25s" aria-hidden="true">
    <div class="kick__rise">
        <div class="kick__clip"><div data-kick>@include('landing.kick', ['id' => 'door'])</div></div>
        <svg class="burst" viewBox="0 0 230 144">@foreach([[34, 52, '#c4a7ff', 0, 60], [22, 84, '#7dd3fc', .06, 50], [52, 28, '#10b981', .1, 40], [186, 30, '#ff80c8', .04, -40], [202, 60, '#f59e0b', .12, -60], [212, 90, '#7c3aed', .08, -50]] as [$x, $y, $c, $d, $from])<rect x="{{ $x }}" y="{{ $y }}" width="9" height="9" fill="{{ $c }}" style="--d:{{ $d }}s;--x:{{ $from }}px;--y:46px"/>@endforeach</svg>
    </div>
    @include('landing.stripe', ['colours' => ['#7c3aed', '#c4a7ff', '#0ea5e9', '#ff80c8', '#10b981', '#f59e0b']])
</div>
