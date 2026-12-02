@props([
    'type' => 'skeleton',
    'rows' => 4,
    'message' => 'Loading data...',
])

@if ($type === 'spinner')
    <div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center py-10 px-4 text-center']) }}>
        <div class="w-9 h-9 rounded-full border-3 border-brand-100 border-t-brand-600 animate-spin"></div>
        <p class="mt-3 text-sm font-medium text-slate-600">{{ $message }}</p>
    </div>
@else
    <div {{ $attributes->merge(['class' => 'space-y-3 animate-pulse']) }}>
        @for ($i = 0; $i < $rows; $i++)
            <div class="flex items-center justify-between gap-4 p-4 rounded-xl border border-slate-100 bg-slate-50/70">
                <div class="flex items-center gap-3 flex-1">
                    <div class="w-9 h-9 rounded-lg bg-slate-200/80 shrink-0"></div>
                    <div class="space-y-2 flex-1 max-w-md">
                        <div class="h-3.5 bg-slate-200/80 rounded w-3/5"></div>
                        <div class="h-2.5 bg-slate-200/60 rounded w-2/5"></div>
                    </div>
                </div>
                <div class="h-6 w-20 bg-slate-200/70 rounded-full"></div>
            </div>
        @endfor
    </div>
@endif
