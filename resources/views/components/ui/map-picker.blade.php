@props([
    'latInputId' => 'latitude',
    'lngInputId' => 'longitude',
    'addrInputId' => 'address_line_1',
    'mapsLinkInputId' => 'google_maps_link',
])

@php
    $uid = uniqid('map_');
@endphp

<div class="space-y-2.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="block text-sm font-medium text-navy-900">
            Interactive Location Picker
        </label>
        <span id="{{ $uid }}_status" class="text-xs text-slate-500">Click anywhere on the map or drag the pin</span>
    </div>

    <div class="flex flex-col sm:flex-row gap-2">
        <input
            type="text"
            id="{{ $uid }}_search"
            placeholder="Search street, town, or landmark..."
            class="flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
        />
        <x-ui.button type="button" id="{{ $uid }}_search_btn" variant="secondary" size="sm" icon="search">
            Find
        </x-ui.button>
        <x-ui.button type="button" id="{{ $uid }}_locate_btn" variant="outline" size="sm" icon="crosshair">
            My GPS
        </x-ui.button>
    </div>

    <div id="{{ $uid }}_results" class="hidden rounded-lg border border-slate-200 bg-white shadow-sm max-h-44 overflow-y-auto"></div>

    <div
        id="{{ $uid }}_canvas"
        data-map-picker
        data-lat-input="{{ $latInputId }}"
        data-lng-input="{{ $lngInputId }}"
        data-addr-input="{{ $addrInputId }}"
        data-maps-link-input="{{ $mapsLinkInputId }}"
        data-search-input="{{ $uid }}_search"
        data-search-btn="{{ $uid }}_search_btn"
        data-results-box="{{ $uid }}_results"
        data-locate-btn="{{ $uid }}_locate_btn"
        data-status-el="{{ $uid }}_status"
        class="h-72 w-full rounded-xl border border-slate-300 overflow-hidden z-10"
    ></div>
</div>
