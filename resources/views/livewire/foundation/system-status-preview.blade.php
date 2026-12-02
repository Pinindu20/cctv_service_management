<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach (['all' => 'All Checks', 'core' => 'Core', 'auth' => 'Auth', 'storage' => 'Storage', 'async' => 'Queues'] as $key => $label)
                <button
                    type="button"
                    wire:click="setFilter('{{ $key }}')"
                    @class([
                        'px-3 py-1.5 rounded-lg text-xs font-medium transition-colors cursor-pointer',
                        'bg-navy-900 text-white' => $filter === $key,
                        'bg-slate-100 text-slate-600 hover:bg-slate-200' => $filter !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="flex items-center gap-1.5">
            <span class="text-xs text-slate-500 mr-1">UI State:</span>
            <x-ui.button size="xs" :variant="$viewState === 'ready' ? 'primary' : 'outline'" wire:click="setViewState('ready')">Data</x-ui.button>
            <x-ui.button size="xs" :variant="$viewState === 'empty' ? 'primary' : 'outline'" wire:click="setViewState('empty')">Empty</x-ui.button>
            <x-ui.button size="xs" :variant="$viewState === 'error' ? 'primary' : 'outline'" wire:click="setViewState('error')">Error</x-ui.button>
        </div>
    </div>

    <div wire:loading.delay class="w-full">
        <x-ui.loading-state type="skeleton" :rows="3" />
    </div>

    <div wire:loading.remove.delay>
        @if ($viewState === 'empty')
            <x-ui.empty-state
                icon="search-x"
                title="No Matching Records"
                description="Reusable empty state component for filtered tables, unassigned tickets, or empty search results."
            >
                <x-ui.button size="sm" variant="outline" wire:click="setViewState('ready')">Reset View</x-ui.button>
            </x-ui.empty-state>
        @elseif ($viewState === 'error')
            <x-ui.error-state
                code="ERR_SYNC_TIMEOUT"
                title="Unable to Retrieve Live Feed"
                description="Reusable error state component for failed API calls, lost connectivity, or unexpected service failures."
            >
                <x-ui.button size="sm" variant="primary" icon="refresh-cw" wire:click="setViewState('ready')">Retry</x-ui.button>
            </x-ui.error-state>
        @else
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Subsystem</th>
                        <th class="px-5 py-3">Configuration</th>
                        <th class="px-5 py-3 text-right">Status</th>
                    </tr>
                </x-slot:head>

                @foreach ($checks as $check)
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="px-5 py-3.5 font-medium text-navy-900">{{ $check['name'] }}</td>
                        <td class="px-5 py-3.5 text-slate-500 font-mono text-xs">{{ $check['detail'] }}</td>
                        <td class="px-5 py-3.5 text-right">
                            <x-ui.badge variant="success" dot>{{ ucfirst($check['status']) }}</x-ui.badge>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>
</div>
