{{-- Illustration du bandeau d'accueil : l'école au soleil (SVG, attributs de présentation seulement). --}}
<svg class="hero-art" viewBox="0 0 420 230" role="img" aria-label="Illustration : le bâtiment de l'école au soleil" preserveAspectRatio="xMidYMax meet">
    <defs>
        <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff4d1"/><stop offset="1" stop-color="#fdf9ef"/></linearGradient>
        <linearGradient id="wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f7dfaa"/><stop offset="1" stop-color="#eac17a"/></linearGradient>
        <linearGradient id="roof" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1f7a4f"/><stop offset="1" stop-color="#0f5a3a"/></linearGradient>
        <radialGradient id="sun" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ffd85a"/><stop offset="1" stop-color="#f2b632" stop-opacity="0"/></radialGradient>
    </defs>
    <rect width="420" height="230" rx="22" fill="url(#sky)"/>
    <circle cx="330" cy="58" r="52" fill="url(#sun)"/>
    <circle cx="330" cy="58" r="20" fill="#ffd23f"/>
    {{-- Collines --}}
    <path d="M0 190c60-24 120-28 190-14s140 10 230-16v70H0z" fill="#cfe7c4"/>
    <path d="M0 206c80-14 160-12 240-2s120 6 180-6v32H0z" fill="#9fd08f"/>
    {{-- Bâtiment --}}
    <rect x="92" y="98" width="200" height="96" fill="url(#wall)"/>
    <rect x="92" y="98" width="200" height="8" fill="#d9a85c"/>
    <path d="M80 100 192 56l112 44z" fill="url(#roof)"/>
    <path d="M80 100 192 56l112 44" fill="none" stroke="#0b4a2f" stroke-width="3"/>
    <rect x="168" y="60" width="48" height="44" fill="url(#wall)"/>
    <path d="M160 64 192 44l32 20z" fill="#0f5a3a"/>
    <circle cx="192" cy="80" r="11" fill="#fff8e6" stroke="#0f5a3a" stroke-width="3"/>
    <path d="M192 74v6l4 3" stroke="#0f5a3a" stroke-width="2.4" fill="none" stroke-linecap="round"/>
    {{-- Fenêtres --}}
    <g fill="#2c7f7a">
        <rect x="106" y="118" width="22" height="22" rx="2"/><rect x="138" y="118" width="22" height="22" rx="2"/>
        <rect x="224" y="118" width="22" height="22" rx="2"/><rect x="256" y="118" width="22" height="22" rx="2"/>
        <rect x="106" y="152" width="22" height="22" rx="2"/><rect x="138" y="152" width="22" height="22" rx="2"/>
        <rect x="224" y="152" width="22" height="22" rx="2"/><rect x="256" y="152" width="22" height="22" rx="2"/>
    </g>
    <g fill="#ffffff" opacity=".45">
        <rect x="108" y="120" width="8" height="18"/><rect x="140" y="120" width="8" height="18"/><rect x="226" y="120" width="8" height="18"/><rect x="258" y="120" width="8" height="18"/>
    </g>
    <rect x="176" y="138" width="32" height="56" rx="16" fill="#0f5a3a"/>
    <rect x="178" y="190" width="28" height="6" fill="#d9a85c"/>
    {{-- Drapeau --}}
    <path d="M192 44V18" stroke="#5b4630" stroke-width="2.4"/>
    <rect x="193" y="18" width="10" height="16" fill="#00853f"/><rect x="203" y="18" width="10" height="16" fill="#fdef42"/><rect x="213" y="18" width="10" height="16" fill="#e31b23"/>
    <path d="M218 22.5l1.2 2.6 2.8.2-2.2 1.8.8 2.7-2.6-1.5-2.4 1.5.7-2.7-2.1-1.8 2.8-.2z" fill="#00853f" transform="translate(-10 0)"/>
    {{-- Arbres --}}
    <g>
        <rect x="40" y="150" width="8" height="46" rx="3" fill="#7a5532"/>
        <ellipse cx="44" cy="138" rx="34" ry="30" fill="#2f9a5b"/>
        <ellipse cx="32" cy="128" rx="18" ry="14" fill="#4fb873"/>
        <rect x="346" y="146" width="8" height="50" rx="3" fill="#7a5532"/>
        <ellipse cx="350" cy="132" rx="36" ry="32" fill="#1f7a4f"/>
        <ellipse cx="362" cy="120" rx="18" ry="14" fill="#3e9f64"/>
    </g>
    {{-- Livres et toque --}}
    <g transform="translate(300 176)">
        <rect x="0" y="16" width="62" height="12" rx="2" fill="#0f5a3a"/>
        <rect x="6" y="5" width="56" height="12" rx="2" fill="#f2b632"/>
        <rect x="2" y="-6" width="54" height="12" rx="2" fill="#2c7f7a"/>
        <rect x="56" y="18" width="4" height="8" fill="#e9f4ee"/><rect x="58" y="7" width="3" height="8" fill="#fff6dc"/>
    </g>
    <g transform="translate(36 20) rotate(-12)">
        <path d="M0 18 34 4l34 14-34 14z" fill="#123a2c"/>
        <path d="M16 25v12c10 7 26 7 36 0V25l-18 7z" fill="#1f5a44"/>
        <path d="M60 21v16" stroke="#f2b632" stroke-width="2.4"/><circle cx="60" cy="39" r="3" fill="#f2b632"/>
    </g>
</svg>
