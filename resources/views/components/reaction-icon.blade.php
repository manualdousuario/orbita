@props(['emoji' => ''])

{{-- Symbolic reaction badge. Size comes from the caller's class (e.g. h-6 w-6). Decorative: label the parent. --}}
@php
    $icon = \App\Support\ReactionIcon::for($emoji);
@endphp

@if ($icon === null)
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full bg-gray-100 leading-none dark:bg-gray-800']) }} aria-hidden="true">
        <span class="text-[0.6em]">{{ $emoji !== '' ? $emoji : '•' }}</span>
    </span>
@else
    {{-- Glyphs: Tabler Icons, filled (MIT, tabler.io/icons). All drawn on a centred 24×24 grid. --}}
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full text-white']) }} style="background-color: {{ $icon['color'] }}" aria-hidden="true">
        @php
            // Faces fill their whole 24px grid, so they read as the badge itself and need more room than the solid glyphs.
            $scale = str_starts_with($icon['glyph'], 'mood-') ? 'h-[78%] w-[78%]' : 'h-[62%] w-[62%]';
        @endphp
        @php
            // Optical centring: each viewBox is shifted to the midpoint of the glyph's bounding-box centre
            // and its centre of mass, so a top-heavy heart or a bottom-heavy thumb sits in the middle of the disc.
            $viewBox = [
                'thumb-up' => '-0.31 0.90 24 24',
                'heart' => '-0.02 -0.78 24 24',
                'mood-happy' => '-0.01 -0.17 24 24',
                'bulb' => '-0.01 0.06 24 24',
                'mood-empty' => '-0.01 -0.07 24 24',
            ][$icon['glyph']] ?? '0 0 24 24';
        @endphp
        <svg viewBox="{{ $viewBox }}" fill="currentColor" class="block {{ $scale }}">
            @switch ($icon['glyph'])
                @case('thumb-up')<path d="M13 3a3 3 0 0 1 2.995 2.824l.005 .176v4h2a3 3 0 0 1 2.98 2.65l.015 .174l.005 .176l-.02 .196l-1.006 5.032c-.381 1.626 -1.502 2.796 -2.81 2.78l-.164 -.008h-8a1 1 0 0 1 -.993 -.883l-.007 -.117l.001 -9.536a1 1 0 0 1 .5 -.865a2.998 2.998 0 0 0 1.492 -2.397l.007 -.202v-1a3 3 0 0 1 3 -3z"/><path d="M5 10a1 1 0 0 1 .993 .883l.007 .117v9a1 1 0 0 1 -.883 .993l-.117 .007h-1a2 2 0 0 1 -1.995 -1.85l-.005 -.15v-7a2 2 0 0 1 1.85 -1.995l.15 -.005h1z"/>@break
                @case('heart')<path d="M6.979 3.074a6 6 0 0 1 4.988 1.425l.037 .033l.034 -.03a6 6 0 0 1 4.733 -1.44l.246 .036a6 6 0 0 1 3.364 10.008l-.18 .185l-.048 .041l-7.45 7.379a1 1 0 0 1 -1.313 .082l-.094 -.082l-7.493 -7.422a6 6 0 0 1 3.176 -10.215z"/>@break
                @case('mood-happy')<path d="M17 3.34a10 10 0 1 1 -14.995 8.984l-.005 -.324l.005 -.324a10 10 0 0 1 14.995 -8.336zm-2 9.66h-6a1 1 0 0 0 -1 1v.05a3.975 3.975 0 0 0 3.777 3.97l.227 .005a4.026 4.026 0 0 0 3.99 -3.79l.006 -.206a1 1 0 0 0 -1 -1.029zm-5.99 -5l-.127 .007a1 1 0 0 0 .117 1.993l.127 -.007a1 1 0 0 0 -.117 -1.993zm6 0l-.127 .007a1 1 0 0 0 .117 1.993l.127 -.007a1 1 0 0 0 -.117 -1.993z"/>@break
                @case('bulb')<path d="M4 11a1 1 0 0 1 .117 1.993l-.117 .007h-1a1 1 0 0 1 -.117 -1.993l.117 -.007h1z"/><path d="M12 2a1 1 0 0 1 .993 .883l.007 .117v1a1 1 0 0 1 -1.993 .117l-.007 -.117v-1a1 1 0 0 1 1 -1z"/><path d="M21 11a1 1 0 0 1 .117 1.993l-.117 .007h-1a1 1 0 0 1 -.117 -1.993l.117 -.007h1z"/><path d="M4.893 4.893a1 1 0 0 1 1.32 -.083l.094 .083l.7 .7a1 1 0 0 1 -1.32 1.497l-.094 -.083l-.7 -.7a1 1 0 0 1 0 -1.414z"/><path d="M17.693 4.893a1 1 0 0 1 1.497 1.32l-.083 .094l-.7 .7a1 1 0 0 1 -1.497 -1.32l.083 -.094l.7 -.7z"/><path d="M14 18a1 1 0 0 1 1 1a3 3 0 0 1 -6 0a1 1 0 0 1 .883 -.993l.117 -.007h4z"/><path d="M12 6a6 6 0 0 1 3.6 10.8a1 1 0 0 1 -.471 .192l-.129 .008h-6a1 1 0 0 1 -.6 -.2a6 6 0 0 1 3.6 -10.8z"/>@break
                @case('mood-empty')<path d="M17 3.34a10 10 0 1 1 -14.995 8.984l-.005 -.324l.005 -.324a10 10 0 0 1 14.995 -8.336zm-2 10.66h-6l-.117 .007a1 1 0 0 0 0 1.986l.117 .007h6l.117 -.007a1 1 0 0 0 0 -1.986l-.117 -.007zm-5.99 -5l-.127 .007a1 1 0 0 0 0 1.986l.117 .007l.127 -.007a1 1 0 0 0 0 -1.986l-.117 -.007zm6 0l-.127 .007a1 1 0 0 0 0 1.986l.117 .007l.127 -.007a1 1 0 0 0 0 -1.986l-.117 -.007z"/>@break
            @endswitch
        </svg>
    </span>
@endif
