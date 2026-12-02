@props([
    'variant' => 'neutral',
    'dot' => false,
    'pulse' => false,
])

@php
    $styles = [
        'neutral' => 'bg-slate-100 text-slate-700 ring-slate-200',
        'primary' => 'bg-brand-50 text-brand-700 ring-brand-200',
        'navy' => 'bg-navy-900 text-white ring-navy-800',
        'info' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'success' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'warning' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'danger' => 'bg-rose-50 text-rose-700 ring-rose-200',
    ];

    $dotColors = [
        'neutral' => 'bg-slate-500',
        'primary' => 'bg-brand-600',
        'navy' => 'bg-brand-400',
        'info' => 'bg-sky-500',
        'success' => 'bg-emerald-500',
        'warning' => 'bg-amber-500',
        'danger' => 'bg-rose-500',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset '.($styles[$variant] ?? $styles['neutral'])]) }}>
    @if ($dot)
        <span class="relative flex h-1.5 w-1.5">
            @if ($pulse)
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75 {{ $dotColors[$variant] ?? $dotColors['neutral'] }}"></span>
            @endif
            <span class="relative inline-flex rounded-full h-1.5 w-1.5 {{ $dotColors[$variant] ?? $dotColors['neutral'] }}"></span>
        </span>
    @endif
    {{ $slot }}
</span>
