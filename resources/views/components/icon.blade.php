@props(['name', 'size' => 20])
{{-- Icônes au trait (SVG en ligne, sans style en ligne : compatible avec la CSP). --}}
<svg {{ $attributes->merge(['class' => 'icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($name)
    @case('home')<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h5v-6h4v6h5V9.5"/>@break
    @case('users')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 14.8c2 .7 3.2 2.4 3.5 5.2"/>@break
    @case('folder')<path d="M4 4h10l6 6v10H4z"/><path d="M14 4v6h6"/><path d="M8 14h8M8 17h5"/>@break
    @case('wallet')<rect x="3" y="6" width="18" height="14" rx="2.5"/><path d="M3 10h18"/><path d="M7 3.5h10"/><circle cx="16.5" cy="15" r="1.2"/>@break
    @case('shield')<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2 2 4-4"/>@break
    @case('book')<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"/><path d="M5 17a3 3 0 0 1 3-3h11"/><path d="M9 8h6"/>@break
    @case('utensils')<path d="M7 3v8M4.5 3v5a2.5 2.5 0 0 0 5 0V3"/><path d="M7 11v10"/><path d="M17 21V3c-2.2 1.2-3.5 3.6-3.5 7v3H17"/>@break
    @case('chat')<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/>@break
    @case('bell')<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>@break
    @case('megaphone')<path d="M3 10v4l3 .5V9.5z"/><path d="M6 9.5 18 4v16L6 14.5"/><path d="M8 15l1.5 5h3L11 15.5"/>@break
    @case('history')<path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3 4v4h4"/><path d="M12 8v4.5l3 2"/>@break
    @case('settings')<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>@break
    @case('search')<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>@break
    @case('notebook')<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M5 7H3.5M5 12H3.5M5 17H3.5"/><path d="M9 8h6M9 12h6M9 16h3"/>@break
    @case('calendar')<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M8 14h3"/>@break
    @case('coins')<ellipse cx="9" cy="7" rx="5.5" ry="2.5"/><path d="M3.5 7v4c0 1.4 2.5 2.5 5.5 2.5s5.5-1.1 5.5-2.5V7"/><path d="M9.5 16.5c.9.3 2 .5 3.5.5 3 0 5.5-1.1 5.5-2.5v-4c0-1.2-1.8-2.2-4.2-2.4"/><path d="M18.5 14.5v4c0 1.4-2.5 2.5-5.5 2.5-1.8 0-3.4-.4-4.4-1"/>@break
    @case('family')<circle cx="7.5" cy="6.5" r="2.5"/><circle cx="16.5" cy="6.5" r="2.5"/><circle cx="12" cy="13" r="2"/><path d="M3 20v-4a4 4 0 0 1 4-4h1"/><path d="M21 20v-4a4 4 0 0 0-4-4h-1"/><path d="M9 20.5v-1.5a3 3 0 0 1 6 0v1.5"/>@break
    @case('user-plus')<circle cx="10" cy="8" r="4"/><path d="M3 20.5c.6-3.8 3.3-6 7-6 1.6 0 3 .4 4.1 1.2"/><path d="M18.5 14v6M15.5 17h6"/>@break
    @case('send')<path d="M21 3 3 10.5l7 2.5 2.5 7z"/><path d="M21 3 10 13"/>@break
    @case('report')<path d="M6 3h9l4 4v14H6z"/><path d="M9 10h7M9 13.5h7M9 17h4"/><path d="m14.5 17.5 1.5 1.5 3-3"/>@break
    @case('clock')<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>@break
    @case('rocket')<path d="M14 4c3-1 5.5-1 6-.5.5.5.5 3-.5 6L13 16l-5-5z"/><path d="m8 11-3.5.5L3 14l4.5 1"/><path d="m13 16-.5 3.5L10 21l-1-4.5"/><circle cx="15.5" cy="8.5" r="1.5"/>@break
    @case('devices')<rect x="3" y="4" width="13" height="10" rx="1.5"/><path d="M6.5 18h6"/><rect x="15" y="9" width="6" height="11.5" rx="1.5"/>@break
    @case('headset')<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13.5" width="4" height="6" rx="1.5"/><rect x="17" y="13.5" width="4" height="6" rx="1.5"/><path d="M19 19.5c0 1.5-2 2-5 2"/>@break
    @case('trophy')<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H4.5c0 3 1.5 4.5 3.7 4.8M16 6h3.5c0 3-1.5 4.5-3.7 4.8"/><path d="M12 13v4M8.5 20.5h7M9.5 17h5v3.5h-5z"/>@break
    @case('arrow-right')<path d="M5 12h14M13 6l6 6-6 6"/>@break
    @case('logout')<path d="M14 4h5v16h-5"/><path d="M10 8l-4 4 4 4M6 12h10"/>@break
    @case('bus')<rect x="4" y="3.5" width="16" height="14" rx="2.5"/><path d="M4 10.5h16M8 3.5v7M16 3.5v7"/><circle cx="8" cy="14.5" r="1"/><circle cx="16" cy="14.5" r="1"/><path d="M6.5 17.5v2.5M17.5 17.5v2.5"/>@break
    @case('chevron')<path d="m6 9 6 6 6-6"/>@break
    @default<circle cx="12" cy="12" r="8"/>
@endswitch
</svg>
