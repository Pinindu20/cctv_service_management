<x-layouts.app title="Customer Portal" subtitle="Overview of your worksites, service complaints, and upcoming appointments">
    <x-slot:headerActions>
        <x-ui.button :href="route('customer.worksites.create')" variant="primary" size="sm" icon="plus">
            Add Worksite
        </x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <x-ui.stat-card label="Customer Code" :value="$summary['customer_code']" icon="badge-check" tone="navy" />
            <x-ui.stat-card label="Worksites" :value="$summary['total_worksites']" icon="building-2" tone="brand" helper="{{ $summary['total_contacts'] }} contacts" />
            <x-ui.stat-card label="Open Complaints" :value="$summary['open_complaints']" icon="ticket" tone="amber" helper="{{ $summary['total_complaints'] }} total" />
            <x-ui.stat-card label="Unread Alerts" :value="$summary['unread_notifications']" icon="bell" tone="emerald" helper="{{ $summary['upcoming_appointments'] }} upcoming visits" />
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-ui.card title="My Worksites" subtitle="Installed locations and contact persons">
                <x-slot:actions>
                    <x-ui.button :href="route('customer.worksites.index')" variant="outline" size="xs">Manage All</x-ui.button>
                </x-slot:actions>

                @if ($worksites->isEmpty())
                    <x-ui.empty-state icon="map-pin-plus" title="No Worksites Added" description="Add your first worksite with interactive map coordinates.">
                        <x-ui.button :href="route('customer.worksites.create')" variant="primary" size="sm" icon="plus">Add Worksite</x-ui.button>
                    </x-ui.empty-state>
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($worksites as $site)
                            <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('customer.worksites.show', $site) }}" class="text-sm font-semibold text-navy-900 hover:text-brand-600">{{ $site->site_name }}</a>
                                    <p class="text-xs text-slate-500 truncate">{{ $site->district?->name }} / {{ $site->town?->name }} · {{ $site->contacts_count }} contacts</p>
                                </div>
                                <x-ui.badge :variant="$site->is_primary ? 'primary' : 'neutral'">{{ $site->is_primary ? 'Primary' : 'Branch' }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card title="Recent Complaints" subtitle="Latest reported issues">
                <x-slot:actions>
                    <x-ui.button :href="route('customer.complaints.index')" variant="outline" size="xs">History</x-ui.button>
                </x-slot:actions>

                @if ($recentComplaints->isEmpty())
                    <x-ui.empty-state icon="ticket" title="No Complaints" description="Your submitted complaints and live statuses will appear here." />
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($recentComplaints as $complaint)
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
        </div>

        <x-ui.card title="Recent & Upcoming Appointments" subtitle="Technician site visits across your worksites">
            <x-slot:actions>
                <x-ui.button :href="route('customer.appointments.index')" variant="outline" size="xs">All Appointments</x-ui.button>
            </x-slot:actions>

            @if ($upcomingAppointments->isEmpty())
                <x-ui.empty-state icon="calendar-clock" title="No Appointments Yet" description="Scheduled and completed technician visits appear here." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($upcomingAppointments as $visit)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-navy-900 truncate">
                                    <span class="font-mono text-xs text-brand-700">{{ $visit->visit_number }}</span> · {{ $visit->worksite?->site_name }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    Tech: {{ $visit->technician?->user?->name ?? 'Pending' }} · {{ $visit->scheduled_start_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                                </p>
                            </div>
                            <x-ui.badge :variant="$visit->status->badgeVariant()">{{ $visit->status->label() }}</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>
    </div>
</x-layouts.app>
