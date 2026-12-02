@props([
    'variant' => 'info',
    'title' => null,
    'dismissible' => true,
])

@php
    $styles = [
        'info' => ['wrap' => 'bg-brand-50/80 border-brand-200 text-brand-900', 'icon' => 'info', 'iconColor' => 'text-brand-600'],
        'success' => ['wrap' => 'bg-emerald-50/80 border-emerald-200 text-emerald-900', 'icon' => 'check-circle-2', 'iconColor' => 'text-emerald-600'],
        'warning' => ['wrap' => 'bg-amber-50/80 border-amber-200 text-amber-900', 'icon' => 'alert-triangle', 'iconColor' => 'text-amber-600'],
        'danger' => ['wrap' => 'bg-rose-50/80 border-rose-200 text-rose-900', 'icon' => 'x-circle', 'iconColor' => 'text-rose-600'],
    ];
    $cfg = $styles[$variant] ?? $styles['info'];
@endphp

<div
    x-data="{ visible: true }"
    x-show="visible"
    x-transition
    {{ $attributes->merge(['class' => 'rounded-xl border px-4 py-3.5 flex items-start gap-3 '.$cfg['wrap']]) }}
    role="alert"
>
    <x-ui.icon :name="$cfg['icon']" class="w-5 h-5 mt-0.5 {{ $cfg['iconColor'] }}" />

    <div class="flex-1 text-sm">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div @class(['text-xs opacity-90 mt-0.5' => (bool) $title])>
            {{ $slot }}
        </div>
    </div>

    @if ($dismissible)
        <button type="button" x-on:click="visible = false" class="p-1 rounded-md opacity-70 hover:opacity-100 cursor-pointer" aria-label="Dismiss">
            <x-ui.icon name="x" class="w-4 h-4" />
        </button>
    @endif
</div>
