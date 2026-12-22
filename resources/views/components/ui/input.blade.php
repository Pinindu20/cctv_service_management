@props([
    'label' => null,
    'name' => null,
    'type' => 'text',
    'hint' => null,
    'error' => null,
    'icon' => null,
    'required' => false,
])

@php
    $inputId = $attributes->get('id', $name ?? uniqid('input_'));
    $resolvedError = $error ?? ($name && $errors->has($name) ? $errors->first($name) : null);
    $isPassword = $type === 'password';
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $inputId }}" class="block text-sm font-medium text-navy-900">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <div class="relative" @if ($isPassword) x-data="{ showPassword: false }" @endif>
        @if ($icon)
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                <x-ui.icon :name="$icon" class="w-4 h-4" />
            </div>
        @endif

        <input
            id="{{ $inputId }}"
            type="{{ $type }}"
            @if ($isPassword) x-bind:type="showPassword ? 'text' : 'password'" @endif
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            {{ $attributes->class([
                'block w-full rounded-lg border bg-white py-2 text-sm text-slate-900 placeholder:text-slate-400 shadow-2xs transition-colors focus:outline-none focus:ring-2',
                'pl-9' => (bool) $icon,
                'pl-3.5' => ! $icon,
                'pr-10' => $isPassword,
                'pr-3.5' => ! $isPassword,
                'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20' => ! $resolvedError,
                'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' => (bool) $resolvedError,
            ]) }}
        />

        @if ($isPassword)
            <button
                type="button"
                x-on:click="showPassword = !showPassword"
                x-bind:aria-label="showPassword ? 'Hide password' : 'Show password'"
                x-bind:title="showPassword ? 'Hide password' : 'Show password'"
                class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 focus:outline-none cursor-pointer"
            >
                <svg x-show="!showPassword" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>
                <svg x-show="showPassword" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>
            </button>
        @endif
    </div>

    @if ($resolvedError)
        <p class="text-xs text-rose-600 flex items-center gap-1">
            <x-ui.icon name="alert-circle" class="w-3.5 h-3.5" />
            <span>{{ $resolvedError }}</span>
        </p>
    @elseif ($hint)
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
