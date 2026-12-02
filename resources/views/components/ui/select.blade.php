@props([
    'label' => null,
    'name' => null,
    'options' => [],
    'placeholder' => 'Select an option...',
    'hint' => null,
    'error' => null,
    'required' => false,
    'selected' => null,
])

@php
    $selectId = $attributes->get('id', $name ?? uniqid('select_'));
    $resolvedError = $error ?? ($name && $errors->has($name) ? $errors->first($name) : null);
    $currentValue = $name ? old($name, $selected) : $selected;
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $selectId }}" class="block text-sm font-medium text-navy-900">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <select
        id="{{ $selectId }}"
        @if ($name) name="{{ $name }}" @endif
        {{ $attributes->class([
            'block w-full rounded-lg border bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs transition-colors focus:outline-none focus:ring-2',
            'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20' => ! $resolvedError,
            'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' => (bool) $resolvedError,
        ]) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected((string) $currentValue === (string) $value)>{{ $text }}</option>
        @endforeach

        {{ $slot }}
    </select>

    @if ($resolvedError)
        <p class="text-xs text-rose-600 flex items-center gap-1">
            <x-ui.icon name="alert-circle" class="w-3.5 h-3.5" />
            <span>{{ $resolvedError }}</span>
        </p>
    @elseif ($hint)
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
