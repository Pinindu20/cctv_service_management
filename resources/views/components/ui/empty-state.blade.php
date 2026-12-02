@props([
    'icon' => 'inbox',
    'title' => 'No records found',
    'description' => 'There are currently no items matching your criteria.',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center py-12 px-6 rounded-xl border border-dashed border-slate-300 bg-slate-50/50']) }}>
    <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 ring-1 ring-brand-100 flex items-center justify-center">
        <x-ui.icon :name="$icon" class="w-6 h-6" />
    </div>
    <h3 class="mt-4 text-sm font-semibold text-navy-900">{{ $title }}</h3>
    <p class="mt-1 text-xs text-slate-500 max-w-sm leading-relaxed">{{ $description }}</p>

    @if (trim($slot) !== '')
        <div class="mt-5 flex items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>
