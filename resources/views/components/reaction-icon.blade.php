@props(['emoji' => ''])

{{-- Symbolic reaction badge. Size comes from the caller's class (e.g. h-6 w-6). Decorative: label the parent. --}}
@php
    $icon = \App\Support\ReactionIcon::for($emoji);
@endphp

@if ($icon === null)
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full bg-gray-100 leading-none dark:bg-gray-800']) }} aria-hidden="true">
        <span class="text-[0.6em]">{{ $emoji !== '' ? $emoji : '•' }}</span>
    </span>
@elseif (isset($icon['face']))
    {{-- Bootstrap Icons (MIT): emoji-grin-fill / emoji-neutral-fill. The face is cut out of the disc, so a white backing shows through. --}}
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 rounded-full bg-white']) }} style="color: {{ $icon['color'] }}" aria-hidden="true">
        <svg viewBox="0 0 16 16" fill="currentColor" class="block h-full w-full">
            @if ($icon['face'] === 'grin')
                <path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16M6.488 7c-.23-.598-.661-1-1.155-1-.493 0-.924.402-1.155 1A2.8 2.8 0 0 1 4 6c0-1.105.597-2 1.333-2 .737 0 1.334.895 1.334 2 0 .364-.065.706-.179 1m5.334 0c-.23-.598-.662-1-1.155-1-.494 0-.925.402-1.155 1a2.8 2.8 0 0 1-.179-1c0-1.105.597-2 1.334-2C11.403 4 12 4.895 12 6c0 .364-.065.706-.178 1M2.696 8.756a.48.48 0 0 1 .382-.118C4.348 8.786 6.448 9 8 9c1.553 0 3.653-.214 4.922-.362a.48.48 0 0 1 .383.118.3.3 0 0 1 .096.29c-.09.47-.242.921-.445 1.342-.263.035-.576.075-.929.115A37 37 0 0 1 8 10.75c-1.475 0-2.934-.123-4.027-.247-.353-.04-.666-.08-.93-.115A5.5 5.5 0 0 1 2.6 9.045a.3.3 0 0 1 .097-.29ZM8 13.5a5.49 5.49 0 0 1-4.256-2.017l.116.014c1.115.126 2.615.253 4.14.253s3.025-.127 4.14-.253l.117-.014A5.49 5.49 0 0 1 8 13.5"/>
            @else
                <path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16M7 6.5C7 7.328 6.552 8 6 8s-1-.672-1-1.5S5.448 5 6 5s1 .672 1 1.5m-3 4a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7a.5.5 0 0 1-.5-.5M10 8c-.552 0-1-.672-1-1.5S9.448 5 10 5s1 .672 1 1.5S10.552 8 10 8"/>
            @endif
        </svg>
    </span>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full text-white']) }} style="background-color: {{ $icon['color'] }}" aria-hidden="true">
        <x-dynamic-component :component="$icon['glyph']" class="h-[68%] w-[68%]" />
    </span>
@endif
