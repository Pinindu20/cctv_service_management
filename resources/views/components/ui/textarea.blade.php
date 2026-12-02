@props([
    'label' => null,
    'name' => null,
    'rows' => 3,
    'hint' => null,
    'error' => null,
    'required' => false,
])

@php
    $textareaId = $attributes->get('id', $name ?? uniqid('textarea_'));
    $resolvedError = $error ?? ($name && $errors->has($name) ? $errors->first($name) : null);
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $textareaId }}" class="block text-sm font-medium text-navy-900">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <textarea
        id="{{ $textareaId }}"
        rows="{{ $rows }}"
        @if ($name) name="{{ $name }}" @endif
        {{ $attributes->class([
            'block w-full rounded-lg border bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 shadow-2xs transition-colors focus:outline-none focus:ring-2',
            'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20' => ! $resolvedError,
            'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' => (bool) $resolvedError,
        ]) }}
    >{{ $slot }}</textarea>

    @if ($resolvedError)
        <p class="text-xs text-rose-600 flex items-center gap-1">
            <x-ui.icon name="alert-circle" class="w-3.5 h-3.5" />
            <span>{{ $resolvedError }}</span>
        </p>
    @elseif ($hint)
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
