@props([
    'title' => null,
    'subtitle' => null,
    'padding' => true,
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-xl border border-slate-200/80 shadow-2xs']) }}>
    @if ($title || isset($actions) || isset($header))
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            @isset($header)
                {{ $header }}
            @else
                <div>
                    @if ($title)
                        <h3 class="text-sm font-semibold text-navy-900">{{ $title }}</h3>
                    @endif
                    @if ($subtitle)
                        <p class="text-xs text-slate-500 mt-0.5">{{ $subtitle }}</p>
                    @endif
                </div>
            @endisset

            @isset($actions)
                <div class="flex items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </div>
    @endif

    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="px-5 py-3.5 bg-slate-50/70 border-t border-slate-100 rounded-b-xl">
            {{ $footer }}
        </div>
    @endisset
</div>
