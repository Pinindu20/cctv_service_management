<x-layouts.app title="{{ $asset->asset_tag }} — {{ $asset->assetTypeLabel() }}" subtitle="Equipment profile, warranty tracking, specifications, and complaint history">
    <x-slot:headerActions>
        <div class="flex flex-wrap items-center gap-2">
            @if ($asset->worksite)
                <x-ui.button :href="route('admin.worksites.show', $asset->worksite)" variant="outline" size="sm" icon="map-pin">
                    View Worksite
                </x-ui.button>
            @endif
            <x-ui.button :href="route('admin.assets.edit', $asset)" variant="primary" size="sm" icon="pencil">
                Edit Asset
            </x-ui.button>
            <form method="POST" action="{{ route('admin.assets.destroy', $asset) }}" onsubmit="return confirm('Archive this equipment asset? Existing complaint history will be preserved.')">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" size="sm" icon="trash-2">Archive</x-ui.button>
            </form>
        </div>
    </x-slot:headerActions>

    @php
        $statusEnum = $asset->statusEnum();
        $warranty = $asset->warranty_expires_at;
        $isExpired = $warranty && $warranty->isPast();
        $isExpiringSoon = $warranty && ! $isExpired && $warranty->lte(now()->addDays(30));
        $specs = $asset->specifications ?? [];
    @endphp

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Details & Complaints --}}
        <div class="lg:col-span-2 space-y-6">
            <x-ui.card title="Hardware & Deployment Details">
                <x-slot:actions>
                    <x-ui.badge :variant="$statusEnum->badgeVariant()" dot>
                        {{ $statusEnum->label() }}
                    </x-ui.badge>
                </x-slot:actions>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                    <div>
                        <p class="text-xs text-slate-500">Asset Tag</p>
                        <p class="font-mono font-bold text-navy-900 mt-0.5">{{ $asset->asset_tag }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Equipment Type</p>
                        <p class="font-semibold text-navy-900 mt-0.5">{{ $asset->assetTypeLabel() }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Brand / Model</p>
                        <p class="font-medium text-navy-900 mt-0.5">{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: '—' }}</p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">Serial Number</p>
                        <p class="font-mono text-xs text-slate-700 mt-0.5">{{ $asset->serial_number ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Installed Location</p>
                        <p class="text-slate-700 mt-0.5">{{ $asset->location_label ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Customer</p>
                        @if ($asset->worksite?->customer)
                            <a href="{{ route('admin.customers.show', $asset->worksite->customer) }}" class="font-medium text-brand-600 hover:underline mt-0.5 block">
                                {{ $asset->worksite->customer->user?->name }} ({{ $asset->worksite->customer->customer_code }})
                            </a>
                        @else
                            <p class="text-slate-400 mt-0.5">—</p>
                        @endif
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">Worksite</p>
                        @if ($asset->worksite)
                            <a href="{{ route('admin.worksites.show', $asset->worksite) }}" class="font-medium text-brand-600 hover:underline mt-0.5 block">
                                {{ $asset->worksite->site_name }}
                            </a>
                            <p class="text-xs text-slate-500">{{ $asset->worksite->district?->name }} / {{ $asset->worksite->town?->name }}</p>
                        @else
                            <p class="text-slate-400 mt-0.5">—</p>
                        @endif
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Installed Date</p>
                        <p class="text-slate-700 mt-0.5">{{ $asset->installed_at?->format('d M Y') ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">Warranty Expiry</p>
                        <div class="mt-0.5">
                            @if (! $warranty)
                                <span class="text-slate-400">Not recorded</span>
                            @elseif ($isExpired)
                                <x-ui.badge variant="danger">Expired {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @elseif ($isExpiringSoon)
                                <x-ui.badge variant="warning">Expiring {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @else
                                <x-ui.badge variant="success">Valid until {{ $warranty->format('d M Y') }}</x-ui.badge>
                            @endif
                        </div>
                    </div>

                    @if ($asset->notes)
                        <div class="sm:col-span-3 pt-2 border-t border-slate-100">
                            <p class="text-xs text-slate-500">Technical Notes</p>
                            <p class="text-slate-700 mt-1 whitespace-pre-line">{{ $asset->notes }}</p>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @if ($specs !== [])
                <x-ui.card title="Technical Specifications">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                        @foreach ($specs as $key => $value)
                            <div>
                                <p class="text-xs text-slate-500">{{ \Illuminate\Support\Str::headline((string) $key) }}</p>
                                <p class="font-mono text-xs font-semibold text-navy-900 mt-0.5">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card title="Linked Complaints & Failure History" subtitle="{{ $asset->complaints->count() }} recorded tickets">
                @if ($asset->complaints->isEmpty())
                    <x-ui.empty-state
                        icon="ticket"
                        title="No Complaints Linked"
                        description="Complaints tagged with this asset will appear here for failure-rate and warranty tracking."
                    />
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($asset->complaints as $complaint)
                            <div class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 hover:bg-slate-50/70">
                                <div class="min-w-0">
                                    <a href="{{ route('admin.complaints.show', $complaint) }}" class="text-sm font-semibold text-navy-900 hover:text-brand-600">
                                        <span class="font-mono text-xs text-brand-700">{{ $complaint->complaint_number }}</span> · {{ $complaint->title }}
                                    </a>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        {{ $complaint->category?->name }}
                                        @if ($complaint->activeAssignment?->technician?->user)
                                            · Tech: {{ $complaint->activeAssignment->technician->user->name }}
                                        @endif
                                        · {{ $complaint->created_at?->timezone(config('app.timezone'))->format('d M Y') }}
                                    </p>
                                </div>
                                <x-ui.badge :variant="$complaint->current_status->badgeVariant()">
                                    {{ $complaint->current_status->label() }}
                                </x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>

        {{-- Sidebar Actions --}}
        <div class="space-y-6">
            <x-ui.card title="Quick Status Update" subtitle="Update current hardware condition">
                <form method="POST" action="{{ route('admin.assets.status', $asset) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <x-ui.select
                        label="Asset Status"
                        name="status"
                        :options="$statuses"
                        :selected="$asset->status"
                        required
                    />
                    <x-ui.button type="submit" variant="primary" size="sm" icon="refresh-cw" class="w-full justify-center">
                        Update Status
                    </x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Inventory Metadata">
                <div class="space-y-2.5 text-xs text-slate-600">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Created</span>
                        <span class="font-medium text-navy-900">{{ $asset->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Last Updated</span>
                        <span class="font-medium text-navy-900">{{ $asset->updated_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Total Failures / Tickets</span>
                        <span class="font-semibold text-navy-900">{{ $asset->complaints->count() }}</span>
                    </div>
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
