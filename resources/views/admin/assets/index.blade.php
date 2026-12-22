<x-layouts.app title="Equipment & Assets" subtitle="Track installed CCTV cameras, NVRs, switches, warranties, and asset maintenance history">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.assets.create')" variant="primary" size="sm" icon="plus">
            Register Asset
        </x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        {{-- Summary KPIs --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-ui.stat-card label="Total Registered Assets" :value="$summary['total']" icon="cctv" tone="navy" />
            <x-ui.stat-card label="Active Equipment" :value="$summary['active']" icon="check-circle-2" tone="emerald" />
            <x-ui.stat-card label="Faulty / Under Repair" :value="$summary['attention']" icon="wrench" tone="rose" />
            <x-ui.stat-card label="Warranty Expiring (30d)" :value="$summary['expiring_soon']" icon="shield-alert" tone="amber" />
        </div>

        {{-- Filters --}}
        <x-ui.card>
            <form method="GET" action="{{ route('admin.assets.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <x-ui.input
                    label="Search"
                    name="search"
                    icon="search"
                    :value="$search"
                    placeholder="Tag, serial, brand, model, site..."
                />

                <x-ui.select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->customer_code.' — '.$c->user?->name])->all()"
                    :selected="$customerId"
                    placeholder="All customers"
                />

                <x-ui.select
                    label="Worksite"
                    name="worksite_id"
                    :options="$worksites->mapWithKeys(fn ($w) => [$w->id => $w->site_name.' ('.$w->customer?->customer_code.')'])->all()"
                    :selected="$worksiteId"
                    placeholder="All worksites"
                />

                <x-ui.select
                    label="Material Type"
                    name="asset_type"
                    :options="$assetTypes"
                    :selected="$assetType"
                    placeholder="All material types"
                />

                <x-ui.select
                    label="Status"
                    name="status"
                    :options="$statuses"
                    :selected="$status"
                    placeholder="All statuses"
                />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route('admin.assets.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Asset Inventory Table --}}
        @if ($assets->isEmpty())
            <x-ui.empty-state
                icon="cctv"
                title="No Equipment & Assets Found"
                description="Register installed CCTV cameras, NVRs, switches, and network devices against customer worksites."
            >
                <x-ui.button :href="route('admin.assets.create')" variant="primary" size="sm" icon="plus">
                    Register First Asset
                </x-ui.button>
            </x-ui.empty-state>
        @else
            <x-ui.table title="Equipment & Asset Registry" subtitle="{{ $assets->total() }} registered assets">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Asset Tag</th>
                        <th class="px-5 py-3">Equipment</th>
                        <th class="px-5 py-3">Customer &amp; Worksite</th>
                        <th class="px-5 py-3">Location / Serial</th>
                        <th class="px-5 py-3">Warranty</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-center">Tickets</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($assets as $asset)
                    @php
                        $statusEnum = $asset->statusEnum();
                        $warranty = $asset->warranty_expires_at;
                        $isExpired = $warranty && $warranty->isPast();
                        $isExpiringSoon = $warranty && ! $isExpired && $warranty->lte(now()->addDays(30));
                    @endphp
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('admin.assets.show', $asset) }}" class="font-mono text-xs font-bold text-brand-700 hover:underline">
                                {{ $asset->asset_tag }}
                            </a>
                        </td>
                        <td class="px-5 py-3.5">
                            <p class="font-semibold text-navy-900 text-sm">{{ $asset->assetTypeLabel() }}</p>
                            <p class="text-xs text-slate-500">
                                {{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: 'Generic / Unspecified' }}
                            </p>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            @if ($asset->worksite)
                                <a href="{{ route('admin.worksites.show', $asset->worksite) }}" class="font-semibold text-navy-900 hover:text-brand-600">
                                    {{ $asset->worksite->site_name }}
                                </a>
                                <p class="text-slate-500">
                                    {{ $asset->worksite->customer?->user?->name }}
                                    @if ($asset->worksite->district)
                                        · {{ $asset->worksite->district->name }}
                                    @endif
                                </p>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-600">
                            <p>{{ $asset->location_label ?: '—' }}</p>
                            @if ($asset->serial_number)
                                <p class="font-mono text-[11px] text-slate-400">SN: {{ $asset->serial_number }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            @if (! $warranty)
                                <span class="text-slate-400">Not recorded</span>
                            @elseif ($isExpired)
                                <x-ui.badge variant="danger">Expired {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @elseif ($isExpiringSoon)
                                <x-ui.badge variant="warning">Expiring {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @else
                                <x-ui.badge variant="success">Until {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$statusEnum->badgeVariant()" dot>
                                {{ $statusEnum->label() }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-center text-sm font-semibold text-navy-900">
                            {{ $asset->complaints_count }}
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button :href="route('admin.assets.show', $asset)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                <x-ui.button :href="route('admin.assets.edit', $asset)" size="xs" variant="outline" icon="pencil">Edit</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $assets->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
