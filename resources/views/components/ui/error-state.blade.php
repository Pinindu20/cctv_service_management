@props([
    'title' => 'Unable to load section',
    'description' => 'An unexpected error occurred while fetching this information. Please try again.',
    'code' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center py-10 px-6 rounded-xl border border-rose-200 bg-rose-50/40']) }}>
    <div class="w-12 h-12 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center">
        <x-ui.icon name="server-crash" class="w-6 h-6" />
    </div>
    @if ($code)
        <span class="mt-3 text-[11px] font-mono font-semibold uppercase tracking-wider text-rose-600">Error {{ $code }}</span>
    @endif
    <h3 class="mt-2 text-sm font-semibold text-navy-950">{{ $title }}</h3>
    <p class="mt-1 text-xs text-slate-600 max-w-md leading-relaxed">{{ $description }}</p>

    @if (trim($slot) !== '')
        <div class="mt-5 flex items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
