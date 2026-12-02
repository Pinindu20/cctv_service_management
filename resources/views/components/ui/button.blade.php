@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'iconRight' => null,
    'wireTarget' => null,
])

@php
    $variants = [
        'primary' => 'bg-brand-600 text-white hover:bg-brand-700 focus-visible:ring-brand-500 shadow-xs border border-transparent',
        'navy' => 'bg-navy-900 text-white hover:bg-navy-800 focus-visible:ring-navy-700 shadow-xs border border-transparent',
        'secondary' => 'bg-brand-50 text-brand-700 hover:bg-brand-100 focus-visible:ring-brand-500 border border-brand-200/70',
        'outline' => 'bg-white text-slate-700 hover:bg-slate-50 focus-visible:ring-brand-500 border border-slate-300 shadow-2xs',
        'ghost' => 'bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 border border-transparent',
        'danger' => 'bg-rose-600 text-white hover:bg-rose-700 focus-visible:ring-rose-500 shadow-xs border border-transparent',
    ];

    $sizes = [
        'xs' => 'px-2.5 py-1.5 text-xs gap-1.5 rounded-md',
        'sm' => 'px-3 py-1.5 text-xs gap-1.5 rounded-lg',
        'md' => 'px-4 py-2 text-sm gap-2 rounded-lg',
        'lg' => 'px-5 py-2.5 text-sm gap-2 rounded-xl',
    ];

    $classes = implode(' ', [
        'inline-flex items-center justify-center whitespace-nowrap font-medium transition-colors duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50 disabled:pointer-events-none cursor-pointer',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="w-4 h-4" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconRight)
            <x-ui.icon :name="$iconRight" class="w-4 h-4" />
        @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }} @if ($wireTarget) wire:loading.attr="disabled" wire:target="{{ $wireTarget }}" @endif>
        @if ($wireTarget)
            <svg wire:loading wire:target="{{ $wireTarget }}" class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        @endif
        @if ($icon)
            @if ($wireTarget)
                <x-ui.icon :name="$icon" class="w-4 h-4" wire:loading.remove wire:target="{{ $wireTarget }}" />
            @else
                <x-ui.icon :name="$icon" class="w-4 h-4" />
            @endif
        @endif
        <span>{{ $slot }}</span>
        @if ($iconRight)
            <x-ui.icon :name="$iconRight" class="w-4 h-4" />
        @endif
    </button>
@endif
