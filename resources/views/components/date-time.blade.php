@props(['value', 'short' => false])

{{--
    Locale-aware date display. Carbon follows APP_LOCALE, and the L/LT/LLL
    presets come from CLDR, so a new language needs no translation strings.
--}}
@php
    $date = filled($value) ? \Illuminate\Support\Carbon::parse($value) : null;
    // Short form for tight spots: drops the year when it is the current one.
    $text = $date === null ? '' : ($short && $date->isCurrentYear()
        ? $date->isoFormat('DD/MM LT')
        : $date->isoFormat('L LT'));
@endphp

@if ($date)
    <span {{ $attributes->merge(['title' => $date->isoFormat('LLL')]) }}>{{ $text }}</span>
@endif
