<x-layouts.app title="Customer Worksites" subtitle="Company-wide worksite directory, GPS coordinates, and site contacts">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.worksites.create')" variant="primary" size="sm" icon="plus">
            Add Worksite
        </x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        <x-ui.card>
            <form method="GET" action="{{ route('admin.worksites.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Site code, name, address, phone..." />
                <x-ui.select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->customer_code.' — '.$c->user->name])->all()"
                    :selected="$customerId"
                    placeholder="All customers"
                />
                <x-ui.select
                    label="District"
                    name="district_id"
                    :options="$districts->pluck('name', 'id')->all()"
                    :selected="$districtId"
                    placeholder="All districts"
                />
                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route('admin.worksites.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($worksites->isEmpty())
            <x-ui.empty-state icon="map-pin" title="No Worksites Found" description="No worksites match your current filters." />
        @else
            <x-ui.table title="Worksites" subtitle="{{ $worksites->total() }} total sites">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Site</th>
                        <th class="px-5 py-3">Customer</th>
                        <th class="px-5 py-3">District / Town</th>
                        <th class="px-5 py-3">Coordinates</th>
                        <th class="px-5 py-3">Contacts</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>
                @foreach ($worksites as $worksite)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('admin.worksites.show', $worksite) }}" class="font-semibold text-navy-900 hover:text-brand-600">{{ $worksite->site_name }}</a>
                            <p class="font-mono text-xs text-slate-500">{{ $worksite->site_code }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-sm">
                            <a href="{{ route('admin.customers.show', $worksite->customer) }}" class="text-brand-600 hover:underline font-medium">
                                {{ $worksite->customer->user->name }}
                            </a>
                            <span class="block font-mono text-[11px] text-slate-500">{{ $worksite->customer->customer_code }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-sm">{{ $worksite->district?->name }} / {{ $worksite->town?->name }}</td>
                        <td class="px-5 py-3.5 text-xs font-mono text-slate-600">
                            @if ($worksite->latitude && $worksite->longitude)
                                {{ $worksite->latitude }}, {{ $worksite->longitude }}
                            @else
                                <span class="text-slate-400">Not pinned</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-sm">{{ $worksite->contacts_count }}</td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button :href="route('admin.worksites.show', $worksite)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                <x-ui.button :href="route('admin.worksites.edit', $worksite)" size="xs" variant="outline" icon="pencil">Edit</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
                <x-slot:pagination>
                    {{ $worksites->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
