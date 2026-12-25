{{-- Line icons used on the public pages, as symbols: <svg><use href="#i-name"/></svg> --}}
<svg class="sr" aria-hidden="true">
    <defs>
        <linearGradient id="logo-b" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#144ab0"/><stop offset="1" stop-color="#0e7cbe"/></linearGradient>
        <linearGradient id="logo-o" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#faa31a"/><stop offset="1" stop-color="#f04e23"/></linearGradient>
    </defs>
    {{-- I-NNOVA's own mark, redrawn from the company shirt. The app icons in public/pwa have the same shapes: white for the portal, navy for the admins. --}}
    <symbol id="i-logo" viewBox="0 0 40 40"><circle cx="20" cy="20" r="18.700" fill="#fff" stroke="#1b5fb4" stroke-width="2.300"/><path d="M11.670 6.920 25.610 20.530V13.700H24.190V16.590L21.630 14.070V10.980H28.330V26.990L11.670 10.740z" fill="url(#logo-b)"/><path d="M28.330 33.080 14.390 19.470V26.300H15.810V23.410L18.370 25.930V29.020H11.670V13.010L28.330 29.260z" fill="url(#logo-o)"/></symbol>
    @php
        $lines = [
            'down' => 'M5 9l7 7 7-7', 'left' => 'M15 5l-7 7 7 7', 'right' => 'M9 5l7 7-7 7', 'arrow' => 'M4 12h16M13 5l7 7-7 7', 'x' => 'M6 6l12 12M18 6 6 18', 'bars' => 'M4 7h16M4 12h16M4 17h16',
            'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.500 20c1-4 4-6 7.500-6s6.500 2 7.500 6',
            'code' => 'M8.500 7 3.500 12l5 5M15.500 7l5 5-5 5M13.500 4.500l-3 15', 'chart' => 'M4 20h16M7 16v-5M12 16V6M17 16v-8', 'shield' => 'M12 3l7.500 2.800v5.700c0 4.500-3 7.900-7.500 9.500-4.500-1.600-7.500-5-7.500-9.500V5.800zM9 12l2.200 2.200L15.200 10', 'cloud' => 'M7 18.500a4 4 0 0 1-.6-7.900 5.500 5.500 0 0 1 10.700-1.200A4.600 4.600 0 0 1 17 18.500z',
            'book' => 'M4.500 5.500c2.500-1 5-1 7.500.8 2.500-1.800 5-1.800 7.500-.8v13c-2.500-1-5-1-7.500.8-2.500-1.800-5-1.800-7.500-.8zM12 6.300v13', 'flask' => 'M9.500 3.500h5M10.500 3.500v6L5 18.500a1.500 1.500 0 0 0 1.300 2h11.400a1.500 1.500 0 0 0 1.300-2l-5.500-9v-6M8 15h8',
            'mic' => 'M12 3.500a3 3 0 0 0-3 3v5a3 3 0 0 0 6 0v-5a3 3 0 0 0-3-3zM5.500 11.500a6.500 6.500 0 0 0 13 0M12 18v2.500', 'growth' => 'M4 17l5-5 4 4 7-8M15 8h5v5', 'talk' => 'M4 5.500h16v11h-8l-4.500 3.500v-3.500H4z', 'market' => 'M4.500 8.500h15v11h-15zM9 8.500v-3h6v3M4.500 13h15',
            'upload' => 'M12 15.500V4.500M7.500 9 12 4.500 16.500 9M4.500 15.500v4h15v-4', 'building' => 'M5 20V5.500L13 3.500V20M13 9h6v11M3 20h18M8 8.500h2M8 12h2M8 15.500h2M16 12.500h.5M16 16h.5',
            'home' => 'M4 11l8-7 8 7v9h-5.500v-5.500h-5V20H4z', 'award' => 'M12 14.500a5.500 5.500 0 1 0 0-11 5.500 5.500 0 0 0 0 11zM8.500 13.500 7 20.500l5-2.500 5 2.500-1.500-7', 'play' => 'M8 5.500v13l10.500-6.500z', 'pencil' => 'M5 19l1-4L16.500 4.500l3 3L9 18z', 'bug' => 'M8.500 9.500h7v5a3.500 3.500 0 0 1-7 0zM9.500 9.500a2.500 2.500 0 0 1 5 0M4.500 8l4 2.500M19.500 8l-4 2.500M4 14h4.500M15.500 14H20M5.500 19l3.500-2.500M18.500 19 15 16.500M12 9.500V18', 'folder' => 'M3.500 6.500h6l2 2.500h9v10h-17z', 'help' => 'M12 20.500a8.500 8.500 0 1 0 0-17 8.500 8.500 0 0 0 0 17zM9.700 9.700a2.400 2.400 0 1 1 3.500 2.200c-.8.400-1.200.900-1.200 1.900M12 16.700v.1', 'mail' => 'M3.500 6h17v12.500h-17zM3.500 7l8.500 6.500L20.500 7', 'check' => 'M5 12.500 10 17.500 19.500 7', 'bag' => 'M6 8.500h12l1 11.500H5zM9 8.500a3 3 0 0 1 6 0', 'shirt' => 'M8.500 4.500 3.500 7.500l2 4 2-1v9h9v-9l2 1 2-4-5-3c-.8 1.500-2 2-3.500 2s-2.700-.5-3.500-2z', 'phone' => 'M7.500 3.500h9v17h-9zM11 17.500h2',
        ];
    @endphp
    @foreach($lines as $name => $d)
        <symbol id="i-{{ $name }}" viewBox="0 0 24 24"><path d="{{ $d }}" fill="none" stroke="currentColor" style="stroke-width:var(--sw,1.7)" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    @endforeach
    <symbol id="i-pause" viewBox="0 0 24 24"><path d="M8 5v14M16 5v14" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></symbol>
    <symbol id="i-start" viewBox="0 0 24 24"><path d="M8 5v14l11-7z" fill="currentColor"/></symbol>
    <symbol id="i-caret" viewBox="0 0 10 10"><path d="M1.500 3.500h7L5 7z" fill="currentColor"/></symbol>
    <symbol id="i-pointer" viewBox="0 0 22 22"><path d="M4 2.500v15l4-3.800 2.600 5.800 2.900-1.300-2.600-5.600h5.600z" fill="#080c15" stroke="#fff" stroke-width="1.500" stroke-linejoin="round"/></symbol>
</svg>
