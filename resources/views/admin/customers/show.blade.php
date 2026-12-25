<x-layouts.app title="{{ $customer->user->name }} ({{ $customer->customer_code }})" subtitle="Customer 360° profile, worksites, complaint history, and maintenance history">
    @php $routePrefix = $routePrefix ?? 'admin'; @endphp
    <x-slot:headerActions>
        <div class="flex items-center gap-2">
            <x-ui.button :href="route($routePrefix.'.customers.outstanding', $customer)" variant="secondary" size="sm" icon="receipt">
                Outstanding
            </x-ui.button>
            @if ($routePrefix === 'technician')
                <x-ui.button :href="route('technician.billing.create', ['customer_id' => $customer->id])" variant="primary" size="sm" icon="file-plus">
                    Invoice / Quote
                </x-ui.button>
            @endif
            @if ($routePrefix === 'admin')
                <x-ui.button :href="route('admin.worksites.create', ['customer_id' => $customer->id])" variant="primary" size="sm" icon="map-pin">
                    Add Worksite
                </x-ui.button>
            @endif
            <x-ui.button :href="route($routePrefix.'.customers.edit', $customer)" variant="outline" size="sm" icon="pencil">
                Edit Customer
            </x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        {{-- Customer Statistics --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-6 gap-4">
            <x-ui.stat-card label="Worksites" :value="$stats['total_worksites']" icon="building-2" tone="brand" />
            <x-ui.stat-card label="Site Contacts" :value="$stats['total_contacts']" icon="phone" tone="navy" />
            <x-ui.stat-card label="Total Complaints" :value="$stats['total_complaints']" icon="ticket" tone="brand" />
            <x-ui.stat-card label="Open Complaints" :value="$stats['open_complaints']" icon="clock-alert" tone="amber" />
            <x-ui.stat-card label="Service Visits" :value="$stats['total_visits']" icon="calendar-clock" tone="navy" />
            <x-ui.stat-card label="Avg Rating" :value="$stats['average_rating'] ? $stats['average_rating'].' / 5' : '—'" icon="star" tone="emerald" />
        </div>

        {{-- Profile Summary & Account Status --}}
        <x-ui.card title="Account Profile">
            <x-slot:actions>
                <div class="flex items-center gap-2">
                    <x-ui.badge :variant="$customer->user->is_active ? 'success' : 'danger'" dot>
                        {{ $customer->user->is_active ? 'Active' : 'Deactivated' }}
                    </x-ui.badge>
                    @if ($customer->user->is_active)
                        <form method="POST" action="{{ route($routePrefix.'.customers.deactivate', $customer) }}">
                            @csrf
                            @method('PATCH')
                            <x-ui.button type="submit" size="xs" variant="danger" icon="user-x">Deactivate</x-ui.button>
                        </form>
                    @else
                        <form method="POST" action="{{ route($routePrefix.'.customers.activate', $customer) }}">
                            @csrf
                            @method('PATCH')
                            <x-ui.button type="submit" size="xs" variant="secondary" icon="user-check">Activate</x-ui.button>
                        </form>
                    @endif
                </div>
            </x-slot:actions>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-xs text-slate-500">Customer Code</p>
                    <p class="font-mono font-semibold text-navy-900 mt-0.5">{{ $customer->customer_code }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Email / Phone</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $customer->user->email }} · {{ $customer->user->phone }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Type / Company</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $customer->customer_type?->label() }} @if($customer->company_name) · {{ $customer->company_name }} @endif</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs text-slate-500">Billing Address</p>
                    <p class="text-slate-700 mt-0.5">{{ $customer->billing_address ?: '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Notes</p>
                    <p class="text-slate-700 mt-0.5">{{ $customer->notes ?: '—' }}</p>
                </div>
            </div>
        </x-ui.card>

        {{-- Worksites --}}
        <x-ui.card title="Customer Worksites" subtitle="Physical locations and site contacts">
            @if ($customer->worksites->isEmpty())
                <x-ui.empty-state icon="map-pin" title="No Worksites" description="No worksites have been added for this customer yet.">
                    @if ($routePrefix === 'admin')
                        <x-ui.button :href="route('admin.worksites.create', ['customer_id' => $customer->id])" size="sm" variant="primary" icon="plus">Add Worksite</x-ui.button>
                    @endif
                </x-ui.empty-state>
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <th class="px-5 py-3">Worksite</th>
                            <th class="px-5 py-3">District / Town</th>
                            <th class="px-5 py-3">Address &amp; Phone</th>
                            <th class="px-5 py-3">Contacts</th>
                            @if ($routePrefix === 'admin')
                                <th class="px-5 py-3 text-right">Actions</th>
                            @endif
                        </tr>
                    </x-slot:head>
                    @foreach ($customer->worksites as $site)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-5 py-3.5">
                                @if ($routePrefix === 'admin')
                                    <a href="{{ route('admin.worksites.show', $site) }}" class="font-semibold text-navy-900 hover:text-brand-600">{{ $site->site_name }}</a>
                                @else
                                    <span class="font-semibold text-navy-900">{{ $site->site_name }}</span>
                                @endif
                                <p class="font-mono text-xs text-slate-500">{{ $site->site_code }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-sm">{{ $site->district?->name }} / {{ $site->town?->name }}</td>
                            <td class="px-5 py-3.5 text-xs text-slate-600">
                                <span class="block text-sm text-slate-700">{{ $site->address_line_1 }}</span>
                                {{ $site->contact_number ?: 'No direct phone' }}
                            </td>
                            <td class="px-5 py-3.5 text-sm">{{ $site->contacts->count() }}</td>
                            @if ($routePrefix === 'admin')
                                <td class="px-5 py-3.5 text-right">
                                    <x-ui.button :href="route('admin.worksites.show', $site)" size="xs" variant="outline" icon="eye">Manage</x-ui.button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Complaint History --}}
            <x-ui.card title="Complaint History" subtitle="{{ $stats['total_complaints'] }} complaints logged">
                @if ($complaints->isEmpty())
                    <x-ui.empty-state icon="ticket" title="No Complaints" description="No service complaints have been logged for this customer." />
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($complaints as $complaint)
                            <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-navy-900 truncate">
                                        <span class="font-mono text-xs text-brand-700">{{ $complaint->complaint_number }}</span> · {{ $complaint->title }}
                                    </p>
                                    <p class="text-xs text-slate-500">{{ $complaint->worksite?->site_name }} · {{ $complaint->category?->name }}</p>
                                </div>
                                <x-ui.badge :variant="$complaint->current_status->badgeVariant()">{{ $complaint->current_status->label() }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            {{-- Maintenance History --}}
            <x-ui.card title="Maintenance History" subtitle="{{ $stats['completed_visits'] }} completed visits · {{ $stats['maintenance_reports'] }} reports">
                @if ($maintenanceHistory->isEmpty())
                    <x-ui.empty-state icon="clipboard-check" title="No Maintenance History" description="Field service visits and reports will appear here." />
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($maintenanceHistory as $visit)
                            <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-navy-900 truncate">
                                        <span class="font-mono text-xs text-brand-700">{{ $visit->visit_number }}</span> · {{ $visit->worksite?->site_name }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        Tech: {{ $visit->technician?->user?->name ?? '—' }} · {{ $visit->scheduled_start_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                                    </p>
                                </div>
                                <x-ui.badge :variant="$visit->status->badgeVariant()">{{ $visit->status->label() }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
