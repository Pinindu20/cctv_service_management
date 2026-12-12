<x-layouts.app title="Live Technician Location Tracking" subtitle="Real-time GPS telemetry across active field technicians (Reverb WebSockets + automatic polling fallback)">
    <div class="space-y-6">
        {{-- Filter & Search Bar --}}
        <x-ui.card>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    @php
                        $filterButtons = [
                            'all' => 'All Active',
                            'on_duty' => 'On-Duty',
                            'en_route' => 'On The Way',
                            'working' => 'Currently Working',
                            'stale' => 'Stale Location',
                        ];
                    @endphp
                    @foreach ($filterButtons as $key => $label)
                        <x-ui.button
                            :href="route('admin.tracking.index', array_filter(['filter' => $key, 'search' => $search]))"
                            size="xs"
                            :variant="$filter === $key ? 'primary' : 'outline'"
                        >
                            {{ $label }}
                        </x-ui.button>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('admin.tracking.index') }}" class="flex items-center gap-2">
                    <input type="hidden" name="filter" value="{{ $filter }}">
                    <x-ui.input name="search" :value="$search" placeholder="Technician name or code..." />
                    <x-ui.button type="submit" size="sm" variant="outline" icon="search">Search</x-ui.button>
                </form>
            </div>
        </x-ui.card>

        {{-- Live Leaflet Map --}}
        <x-ui.card title="Live Technician Fleet Map" subtitle="Real-time via Laravel Reverb · Stale threshold: {{ $staleThresholdMinutes }} mins · Channel: private-admin.technician-locations">
            <div
                id="admin-live-tracking-map"
                data-ajax-preserve
                data-feed-url="{{ route('admin.tracking.feed', ['filter' => $filter, 'search' => $search]) }}"
                data-poll-seconds="{{ $pollSeconds }}"
                data-initial-technicians='@json($technicians)'
                class="w-full h-96 rounded-xl border border-slate-200 z-0"
            ></div>
        </x-ui.card>

        {{-- Live Technicians Directory Table --}}
        <x-ui.table title="Technician Telemetry" subtitle="{{ $technicians->count() }} technician(s) matching filter">
            <x-slot:head>
                <tr>
                    <th class="px-5 py-3">Technician</th>
                    <th class="px-5 py-3">Current Zone &amp; Coords</th>
                    <th class="px-5 py-3">Tracking Status</th>
                    <th class="px-5 py-3">Assigned Complaint</th>
                    <th class="px-5 py-3">Job Status</th>
                    <th class="px-5 py-3">Last Updated (Asia/Colombo)</th>
                </tr>
            </x-slot:head>
            @forelse ($technicians as $tech)
                <tr class="hover:bg-slate-50/80">
                    <td class="px-5 py-3.5 text-xs">
                        <p class="font-bold text-navy-900">{{ $tech['name'] }}</p>
                        <p class="font-mono text-slate-500">{{ $tech['employee_code'] }} (ID #{{ $tech['id'] }})</p>
                    </td>
                    <td class="px-5 py-3.5 text-xs">
                        <p class="font-medium text-navy-900">{{ $tech['current_location_label'] }}</p>
                        @if ($tech['latitude'] !== null && $tech['longitude'] !== null)
                            <p class="font-mono text-slate-500">{{ number_format($tech['latitude'], 5) }}, {{ number_format($tech['longitude'], 5) }}</p>
                        @else
                            <p class="text-slate-400 italic">No coordinates recorded</p>
                        @endif
                    </td>
                    <td class="px-5 py-3.5">
                        @php
                            $variant = match($tech['tracking_status']) {
                                'live' => 'success',
                                'stale' => 'amber',
                                default => 'neutral',
                            };
                        @endphp
                        <x-ui.badge :variant="$variant" dot>{{ ucfirst(str_replace('_', ' ', $tech['tracking_status'])) }}</x-ui.badge>
                    </td>
                    <td class="px-5 py-3.5 text-xs">
                        @if ($tech['assigned_complaint_number'])
                            <a href="{{ route('admin.complaints.show', $tech['assigned_complaint_id']) }}" class="font-mono font-semibold text-brand-700 hover:underline">
                                {{ $tech['assigned_complaint_number'] }}
                            </a>
                            <p class="text-slate-600 truncate max-w-48">{{ $tech['assigned_complaint_title'] }}</p>
                        @else
                            <span class="text-slate-400 italic">None</span>
                        @endif
                    </td>
                    <td class="px-5 py-3.5 text-xs font-medium text-slate-700">{{ $tech['job_status_label'] }}</td>
                    <td class="px-5 py-3.5 text-xs text-slate-500">{{ $tech['last_updated_human'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-500">No technicians match the selected live tracking filter.</td>
                </tr>
            @endforelse
        </x-ui.table>
    </div>
</x-layouts.app>
