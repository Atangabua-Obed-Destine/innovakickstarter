{{-- I-NNOVA's line, the way it stands on the company shirt: "Driven by STEM to solve real world problems".
     Each letter carries its own small thing: a flask, a circuit, a gear and an atom. They move, unless the device asks for calm. --}}
<svg class="stem" viewBox="0 0 330 158" role="img" aria-label="I-NNOVA: driven by STEM to solve real world problems">
    <g class="stem__line">
        <path d="M22 66c-2-10 4-18 12-27l8-9c3-3 6-4 10-4h18"/><circle cx="74" cy="26" r="3" class="o"/><circle cx="22" cy="70" r="3"/>
        <path class="o" d="M205 18h30M201 25h38M198 32h26"/>
    </g>
    <g transform="skewX(-9)">
        <text x="90" y="34" class="stem__s">Driven by</text>
        <g class="stem__b">
            <text x="42" y="116">S</text><text x="102" y="116" class="o">T</text><text x="160" y="116">E</text><text x="215" y="116" class="o">M</text>
        </g>
        <text x="58" y="148" class="stem__s stem__s--l">to solve real world <tspan class="o">problems</tspan></text>
    </g>
    {{-- S: a flask --}}
    <g class="stem__flask"><path class="w" d="M47 86h10v8l10 15c2 4 0 7-5 7H42c-5 0-7-3-5-7l10-15z"/><path class="o" d="M43.500 102h17l5 7.500c1 2 0 3.500-3 3.500h-21c-3 0-4-1.500-3-3.500z"/><circle cx="49" cy="106" r="1.700"/><circle cx="55" cy="108" r="1.300"/><circle cx="52" cy="103" r="1.100"/><path class="r" d="M44.500 85.500h15"/></g>
    {{-- T: a circuit --}}
    <g class="stem__wire"><path d="M98 63h11l4 4v37M135 64h-7l-8 7v17"/><circle cx="113" cy="106.500" r="2.500"/><circle cx="120" cy="90.500" r="2.500"/><circle cx="137.500" cy="64" r="2.500"/><path class="stem__run" d="M98 63h11l4 4v37"/></g>
    {{-- E: a gear --}}
    <g transform="translate(150 96)"><circle r="19.500" class="w"/><g class="stem__gear">@for($i = 0; $i < 8; $i++)<rect x="-3.600" y="-17.500" width="7.200" height="8" rx="1.600" transform="rotate({{ $i * 45 }})"/>@endfor<circle r="12.800"/></g><circle r="7" class="o"/></g>
    {{-- M: an atom --}}
    <g transform="translate(281 101)"><circle r="16" class="w" opacity=".92"/><g class="stem__atom">@foreach([0, 60, 120] as $i => $turn)<g transform="rotate({{ $turn }})"><ellipse rx="21" ry="8"/><circle r="2.700" class="{{ $i === 1 ? '' : 'o' }}"><animateMotion dur="{{ 3.4 + $i * .7 }}s" repeatCount="indefinite" path="M21 0A21 8 0 1 1-21 0 21 8 0 1 1 21 0"/></circle></g>@endforeach<circle r="4.200" class="n"/></g></g>
</svg>
