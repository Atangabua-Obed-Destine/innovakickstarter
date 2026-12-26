{{-- "Nova", the IKS mascot (called Kick at first; file and class names still say kick): a small robot that wears the logo's lightning bolt.
     $id keeps the gradient names unique on the page; $full adds the body and the jet flame. --}}
@php $full = $full ?? false; @endphp
<svg class="kick" viewBox="0 0 200 {{ $full ? 262 : 178 }}" aria-hidden="true">
    <defs>
        <radialGradient id="{{ $id }}-shell" cx=".34" cy=".2" r="1"><stop offset="0" stop-color="#b9d3ff"/><stop offset=".3" stop-color="#4b86e8"/><stop offset=".68" stop-color="#0f48a8"/><stop offset="1" stop-color="#00145c"/></radialGradient>
        <linearGradient id="{{ $id }}-glass" x1="0" y1="0" x2=".5" y2="1"><stop offset="0" stop-color="#123a7c"/><stop offset=".5" stop-color="#061c4a"/><stop offset="1" stop-color="#030f2e"/></linearGradient>
        <linearGradient id="{{ $id }}-gold" x1="0" y1="0" x2=".4" y2="1"><stop offset="0" stop-color="#ffe2bd"/><stop offset=".4" stop-color="#fb8b24"/><stop offset="1" stop-color="#e04e0a"/></linearGradient>
        <linearGradient id="{{ $id }}-eye" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e9fbff"/><stop offset=".55" stop-color="#8be7ff"/><stop offset="1" stop-color="#4cc3ff"/></linearGradient>
        <linearGradient id="{{ $id }}-flame" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe9cf"/><stop offset=".45" stop-color="#fb8b24"/><stop offset="1" stop-color="#ff9a4d" stop-opacity=".2"/></linearGradient>
        <radialGradient id="{{ $id }}-glow"><stop offset="0" stop-color="#6ee0ff" stop-opacity=".55"/><stop offset="1" stop-color="#6ee0ff" stop-opacity="0"/></radialGradient>
    </defs>
    @if($full)
        <g>
            <path class="k-flame" d="M84 226c-2 14 6 22 8 34 6-10 10-20 8-34z" fill="url(#{{ $id }}-flame)"/>
            <path class="k-flame" style="animation-delay:-.14s" d="M103 226c-2 14 5 21 8 30 5-9 8-17 7-30z" fill="url(#{{ $id }}-flame)"/>
            <rect x="82" y="214" width="18" height="14" rx="6" fill="#e04e0a"/><rect x="102" y="214" width="18" height="14" rx="6" fill="#b63c05"/>
            <ellipse cx="54" cy="188" rx="13" ry="20" transform="rotate(34 54 188)" fill="url(#{{ $id }}-shell)"/>
            <ellipse cx="148" cy="184" rx="13" ry="20" transform="rotate(-52 148 184)" fill="url(#{{ $id }}-shell)"/>
            <path d="M62 170c0-14 16-20 39-20s39 6 39 20c0 30-14 52-39 52s-39-22-39-52z" fill="url(#{{ $id }}-shell)"/>
            <circle cx="101" cy="190" r="11" fill="#04174a"/><circle cx="101" cy="190" r="6.5" fill="url(#{{ $id }}-gold)"/>
        </g>
    @endif
    <g class="k-head">
        <g class="k-bolt">
            <path d="M107 6 72 48h23l-5 26 38-44h-24z" fill="#b63c05" transform="translate(3 3)"/>
            <path d="M107 6 72 48h23l-5 26 38-44h-24z" fill="url(#{{ $id }}-gold)" stroke="#fff0df" stroke-opacity=".7" stroke-width="1.5" stroke-linejoin="round"/>
        </g>
        <rect x="14" y="98" width="24" height="38" rx="11" fill="url(#{{ $id }}-gold)"/>
        <rect x="162" y="98" width="24" height="38" rx="11" fill="#e04e0a"/>
        <path d="M100 60c52 0 74 20 74 58 0 36-22 54-74 54s-74-18-74-54c0-38 22-58 74-58z" fill="url(#{{ $id }}-shell)"/>
        <path d="M44 88c10-14 28-20 52-21" stroke="#fff" stroke-opacity=".5" stroke-width="6" stroke-linecap="round" fill="none"/>
        <g class="k-visor">
            <path d="M100 83c38 0 55 12 55 36 0 23-17 35-55 35s-55-12-55-35c0-24 17-36 55-36z" fill="url(#{{ $id }}-glass)" stroke="#04174a" stroke-width="2"/>
            <g class="k-eyes">
                <ellipse cx="78" cy="116" rx="21" ry="21" fill="url(#{{ $id }}-glow)"/><ellipse cx="122" cy="116" rx="21" ry="21" fill="url(#{{ $id }}-glow)"/>
                <g class="k-lid"><rect x="69.500" y="102" width="17" height="27" rx="8.500" fill="url(#{{ $id }}-eye)"/><circle cx="75" cy="109" r="3" fill="#fff"/></g>
                <g class="k-lid"><rect x="113.500" y="102" width="17" height="27" rx="8.500" fill="url(#{{ $id }}-eye)"/><circle cx="119" cy="109" r="3" fill="#fff"/></g>
                <path d="M91 135c4 5 14 5 18 0" stroke="#8be7ff" stroke-width="3.500" stroke-linecap="round" fill="none"/>
                <path d="M57 130h6v6h-6zM137 130h6v6h-6z" fill="#ff9a4d" fill-opacity=".85"/>
            </g>
            <path class="k-gloss" d="M58 104c6-10 18-14 34-15" stroke="#fff" stroke-opacity=".28" stroke-width="5" stroke-linecap="round" fill="none"/>
        </g>
    </g>
</svg>
