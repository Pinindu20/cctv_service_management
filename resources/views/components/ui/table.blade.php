@props([
    'title' => null,
    'subtitle' => null,
    'headClass' => 'bg-slate-50/80 text-slate-500',
    'titleClass' => 'text-navy-900',
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden']) }}>
    @if ($title || isset($toolbar))
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            @if ($title)
                <div>
                    <h3 class="text-sm font-semibold {{ $titleClass }}">{{ $title }}</h3>
                    @if ($subtitle)
                        <p class="text-xs text-slate-500 mt-0.5">{{ $subtitle }}</p>
                    @endif
                </div>
            @endif

            @isset($toolbar)
                <div class="flex flex-wrap items-center gap-2 ml-auto">
                    {{ $toolbar }}
                </div>
            @endisset
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200/80 text-left text-sm">
            @isset($head)
                <thead class="text-xs font-semibold uppercase tracking-wider {{ $headClass }}">
                    {{ $head }}
                </thead>
            @endisset

            <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @isset($pagination)
        <div class="px-5 py-3.5 bg-slate-50/70 border-t border-slate-100">
            {{ $pagination }}
        </div>
    @endisset
</div>
