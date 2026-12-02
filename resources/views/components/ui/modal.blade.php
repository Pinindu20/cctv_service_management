@props([
    'name',
    'title' => null,
    'subtitle' => null,
    'maxWidth' => 'lg',
    'show' => false,
])

@php
    $widths = [
        'sm' => 'sm:max-w-md',
        'md' => 'sm:max-w-lg',
        'lg' => 'sm:max-w-2xl',
        'xl' => 'sm:max-w-4xl',
    ];
@endphp

<div
    x-data="{ open: @js($show) }"
    x-on:open-modal.window="if ($event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}') open = true"
    x-on:close-modal.window="if (! $event.detail || $event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}') open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0"
    role="dialog"
    aria-modal="true"
>
    <div
        x-show="open"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:click="open = false"
        class="fixed inset-0 bg-navy-950/60 backdrop-blur-xs"
    ></div>

    <div
        x-show="open"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        class="relative mx-auto w-full {{ $widths[$maxWidth] ?? $widths['lg'] }} bg-white rounded-2xl shadow-2xl border border-slate-200/80 overflow-hidden mt-8 sm:mt-16"
    >
        @if ($title || isset($header))
            <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
                @isset($header)
                    {{ $header }}
                @else
                    <div>
                        <h3 class="text-base font-semibold text-navy-950">{{ $title }}</h3>
                        @if ($subtitle)
                            <p class="text-xs text-slate-500 mt-0.5">{{ $subtitle }}</p>
                        @endif
                    </div>
                @endisset

                <button
                    type="button"
                    x-on:click="open = false"
                    class="rounded-lg p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
                    aria-label="Close modal"
                >
                    <x-ui.icon name="x" class="w-4 h-4" />
                </button>
            </div>
        @endif

        <div class="p-6">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2.5">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
