@props([
    'label',
    'value',
    'icon' => 'activity',
    'tone' => 'brand',
    'trend' => null,
    'trendUp' => true,
    'helper' => null,
])

@php
    $tones = [
        'brand' => 'bg-brand-50 text-brand-600 ring-brand-100',
        'navy' => 'bg-navy-900 text-white ring-navy-800',
        'emerald' => 'bg-emerald-50 text-emerald-600 ring-emerald-100',
        'amber' => 'bg-amber-50 text-amber-600 ring-amber-100',
        'rose' => 'bg-rose-50 text-rose-600 ring-rose-100',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'bg-white rounded-xl border border-slate-200/80 p-5 shadow-2xs hover:border-slate-300/80 transition-colors']) }}>
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">{{ $label }}</p>
            <p class="mt-2 text-2xl font-bold tracking-tight text-navy-950">{{ $value }}</p>
        </div>
        <div class="w-10 h-10 rounded-xl flex items-center justify-center ring-1 {{ $tones[$tone] ?? $tones['brand'] }}">
            <x-ui.icon :name="$icon" class="w-5 h-5" />
        </div>
    </div>

    @if ($trend || $helper)
        <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
            @if ($trend)
                <span @class([
                    'inline-flex items-center gap-1 font-medium',
                    'text-emerald-600' => $trendUp,
                    'text-rose-600' => ! $trendUp,
                ])>
                    <x-ui.icon :name="$trendUp ? 'trending-up' : 'trending-down'" class="w-3.5 h-3.5" />
                    {{ $trend }}
                </span>
            @endif
            @if ($helper)
                <span class="text-slate-500 truncate">{{ $helper }}</span>
            @endif
        </div>
    @endif
</div>
