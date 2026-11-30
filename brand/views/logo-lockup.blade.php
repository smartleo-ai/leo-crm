{{-- Leo CRM's mark and name, in place of Relaticle's (its trademark policy: a house hosting it for others
     uses its own name and logo). The mark is Leo's, from leo-company/brand/logo.svg. --}}
@props([
    'showWordmark' => true,
    'size' => 'md',
])

@php
    $sizeMap = [
        'sm' => 'h-7',
        'md' => 'h-8',
        'lg' => 'h-10',
    ];
    $heightClass = $sizeMap[$size] ?? $sizeMap['md'];
    $viewWidth = $showWordmark ? 250 : 64;
@endphp

<svg
    width="{{ $viewWidth }}"
    height="64"
    viewBox="0 0 {{ $viewWidth }} 64"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    role="img"
    aria-label="Leo CRM"
    {{ $attributes->class("w-auto {$heightClass}") }}
>
    <g fill="none" stroke="#2447C9" stroke-width="2.6" stroke-linecap="round">
        <path d="M32 32 L10 23 M32 32 L31 8 M32 32 L52 15 M32 32 L56 41 M32 32 L41 56 M32 32 L17 50"/>
        <path d="M10 23 L31 8 L52 15 L56 41 L41 56 L17 50 Z"/>
    </g>
    <g fill="#2447C9">
        <circle cx="32" cy="32" r="9"/>
        <circle cx="10" cy="23" r="5.2"/>
        <circle cx="31" cy="8" r="4.2"/>
        <circle cx="52" cy="15" r="6.2"/>
        <circle cx="56" cy="41" r="4.8"/>
        <circle cx="41" cy="56" r="4.4"/>
        <circle cx="17" cy="50" r="6.6"/>
    </g>

    @if ($showWordmark)
        <text x="74" y="45" fill="currentColor" font-family="Inter, ui-sans-serif, system-ui, sans-serif"
              font-size="38" font-weight="700" letter-spacing="-0.5">Leo CRM</text>
    @endif
</svg>
