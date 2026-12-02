<div class="space-y-6">
    {{-- Embedded JSON payload for Chart.js --}}
    <script id="admin-dashboard-charts-data" type="application/json">@json($charts)</script>

    @if (session('dashboard_notice'))
        <x-ui.alert variant="success" title="Updated">{{ session('dashboard_notice') }}</x-ui.alert>
    @endif

    {{-- Controls Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <span class="text-xs font-medium text-slate-500">Trend Range:</span>
            @foreach ([3 => '3 Months', 6 => '6 Months', 12 => '12 Months'] as $months => $label)
                <button
                    type="button"
                    wire:click="setChartMonths({{ $months }})"
                    @class([
                        'px-3 py-1.5 rounded-lg text-xs font-medium transition-colors cursor-pointer',
                        'bg-navy-900 text-white' => $chartMonths === $months,
                        'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' => $chartMonths !== $months,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <x-ui.button
            variant="outline"
            size="sm"
            icon="refresh-cw"
            wire:click="refreshDashboard"
            wireTarget="refreshDashboard,setChartMonths"
        >
            Refresh Live Data
        </x-ui.button>
    </div>

    {{-- Row 1: Primary Entity & Workforce KPIs --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <x-ui.stat-card label="Total Customers" :value="$stats['total_customers']" icon="users" tone="brand" />
        <x-ui.stat-card label="Total Worksites" :value="$stats['total_worksites']" icon="building-2" tone="navy" />
        <x-ui.stat-card label="Total Technicians" :value="$stats['total_technicians']" icon="hard-hat" tone="navy" />
        <x-ui.stat-card label="Approved Techs" :value="$stats['approved_technicians']" icon="user-check" tone="emerald" />
        <x-ui.stat-card label="Pending Approvals" :value="$stats['pending_technician_approvals']" icon="clock-alert" tone="amber" />
        <x-ui.stat-card label="Total Complaints" :value="$stats['total_complaints']" icon="ticket" tone="brand" />
    </div>

    {{-- Row 2: Complaint & Maintenance Operations KPIs --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <x-ui.stat-card label="Pending Complaints" :value="$stats['pending_complaints']" icon="inbox" tone="amber" />
        <x-ui.stat-card label="Assigned Complaints" :value="$stats['assigned_complaints']" icon="user-plus" tone="brand" />
        <x-ui.stat-card label="Scheduled Visits" :value="$stats['scheduled_appointments']" icon="calendar-clock" tone="brand" />
        <x-ui.stat-card label="In Progress Jobs" :value="$stats['in_progress_jobs']" icon="wrench" tone="navy" />
        <x-ui.stat-card label="Completed Jobs" :value="$stats['completed_jobs']" icon="check-circle-2" tone="emerald" />
        <x-ui.stat-card label="Cancelled" :value="$stats['cancelled_complaints']" icon="x-circle" tone="rose" />
    </div>

    {{-- Charts Grid (6 Real-DB Charts) --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <x-ui.card title="Monthly Complaint Trends" subtitle="Submitted vs resolved complaints ({{ $chartMonths }} months)">
                <div wire:ignore class="h-72 relative">
                    <canvas id="chart-monthly-complaints"></canvas>
                </div>
            </x-ui.card>
        </div>

        <x-ui.card title="Complaints by Status" subtitle="Current lifecycle distribution">
            <div wire:ignore class="h-72 relative">
                <canvas id="chart-complaints-status"></canvas>
            </div>
        </x-ui.card>

        <x-ui.card title="Complaints by Category" subtitle="Service domain breakdown">
            <div wire:ignore class="h-72 relative">
                <canvas id="chart-complaints-category"></canvas>
            </div>
        </x-ui.card>

        <x-ui.card title="District-wise Complaints" subtitle="Top affected service districts">
            @if (empty($charts['district_wise_complaints']['labels']))
                <x-ui.empty-state icon="map" title="No District Complaint Data" description="District metrics appear once complaints are logged against worksites." />
            @else
                <div wire:ignore class="h-72 relative">
                    <canvas id="chart-district-complaints"></canvas>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card title="Technician Performance" subtitle="Completed jobs & submitted reports">
            @if (empty($charts['technician_performance']['labels']))
                <x-ui.empty-state icon="hard-hat" title="No Approved Technicians" description="Approve technicians to track completed visits and submitted reports." />
            @else
                <div wire:ignore class="h-72 relative">
                    <canvas id="chart-technician-performance"></canvas>
                </div>
            @endif
        </x-ui.card>
    </div>

    <x-ui.card title="Customer Growth" subtitle="Cumulative customer base and monthly signups ({{ $chartMonths }} months)">
        <div wire:ignore class="h-64 relative">
            <canvas id="chart-customer-growth"></canvas>
        </div>
    </x-ui.card>

    {{-- Operational Sections Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- 1. Recent Complaints --}}
        <x-ui.card title="Recent Complaints" subtitle="Latest customer & staff reported tickets">
            <x-slot:actions>
                <x-ui.button :href="route('admin.module', 'complaints')" variant="outline" size="xs">View All</x-ui.button>
            </x-slot:actions>

            @if ($sections['recent_complaints']->isEmpty())
                <x-ui.empty-state icon="ticket" title="No Complaints Logged" description="Submitted customer and technician service tickets will appear here." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($sections['recent_complaints'] as $complaint)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/70">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-xs font-semibold text-brand-700">{{ $complaint->complaint_number }}</span>
                                    <span class="text-sm font-medium text-navy-900 truncate">{{ $complaint->title }}</span>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5 truncate">
                                    {{ $complaint->customer?->user?->name }} · {{ $complaint->worksite?->site_name }} · {{ $complaint->category?->name }}
                                </p>
                            </div>
                            <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>
                                {{ $complaint->current_status->label() }}
                            </x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 2. Pending Technician Approvals --}}
        <x-ui.card title="Pending Technician Approvals" subtitle="Review and approve newly registered field staff">
            <x-slot:actions>
                <x-ui.button :href="route('admin.users.index', ['role' => 'technician', 'approval' => 'pending'])" variant="outline" size="xs">Manage</x-ui.button>
            </x-slot:actions>

            @if ($sections['pending_technicians']->isEmpty())
                <x-ui.empty-state icon="check-circle-2" title="All Caught Up" description="No technician applications are waiting for approval." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($sections['pending_technicians'] as $tech)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/70">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-navy-900 truncate">{{ $tech->user?->name }}</p>
                                <p class="text-xs text-slate-500 truncate">
                                    {{ $tech->employee_code }} · {{ $tech->position?->name }} · {{ $tech->district?->name }}
                                </p>
                            </div>
                            <x-ui.button
                                size="xs"
                                variant="primary"
                                icon="check"
                                wire:click="approveTechnician({{ $tech->id }})"
                                wireTarget="approveTechnician({{ $tech->id }})"
                            >
                                Approve
                            </x-ui.button>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 3. Upcoming Appointments --}}
        <x-ui.card title="Upcoming Appointments" subtitle="Scheduled field visits (Asia/Colombo)">
            <x-slot:actions>
                <x-ui.button :href="route('admin.module', 'appointments')" variant="outline" size="xs">Schedule</x-ui.button>
            </x-slot:actions>

            @if ($sections['upcoming_appointments']->isEmpty())
                <x-ui.empty-state icon="calendar-clock" title="No Upcoming Appointments" description="Scheduled technician service visits will appear here." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($sections['upcoming_appointments'] as $visit)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/70">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-navy-900 truncate">
                                    <span class="font-mono text-xs text-brand-700">{{ $visit->visit_number }}</span>
                                    · {{ $visit->worksite?->site_name }}
                                </p>
                                <p class="text-xs text-slate-500 truncate">
                                    Tech: {{ $visit->technician?->user?->name }} · {{ $visit->scheduled_start_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                                </p>
                            </div>
                            <x-ui.badge variant="info" dot>{{ $visit->status->label() }}</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 4. Active Maintenance Jobs --}}
        <x-ui.card title="Active Maintenance Jobs" subtitle="Technicians currently en route, arrived, or on site">
            <x-slot:actions>
                <x-ui.button :href="route('admin.module', 'live-tracking')" variant="outline" size="xs">Live Map</x-ui.button>
            </x-slot:actions>

            @if ($sections['active_maintenance_jobs']->isEmpty())
                <x-ui.empty-state icon="wrench" title="No Active Field Jobs" description="Jobs marked en-route, arrived, or in-progress appear here in real time." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($sections['active_maintenance_jobs'] as $job)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/70">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-navy-900 truncate">
                                    {{ $job->technician?->user?->name }} — {{ $job->worksite?->site_name }}
                                </p>
                                <p class="text-xs text-slate-500 truncate">
                                    {{ $job->visit_number }} @if($job->complaint) · {{ $job->complaint->complaint_number }} @endif
                                </p>
                            </div>
                            <x-ui.badge :variant="$job->status->badgeVariant()" dot pulse>{{ $job->status->label() }}</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 5. Recently Registered Customers --}}
        <x-ui.card title="Recently Registered Customers" subtitle="Latest customer accounts and registered worksites">
            <x-slot:actions>
                <x-ui.button :href="route('admin.users.index', ['role' => 'customer'])" variant="outline" size="xs">All Customers</x-ui.button>
            </x-slot:actions>

            @if ($sections['recent_customers']->isEmpty())
                <x-ui.empty-state icon="users" title="No Customers Registered" description="Newly registered customers will appear here." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($sections['recent_customers'] as $customer)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50/70">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-navy-900 truncate">{{ $customer->user?->name }}</p>
                                <p class="text-xs text-slate-500 truncate">
                                    <span class="font-mono">{{ $customer->customer_code }}</span> · {{ $customer->user?->email }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <x-ui.badge variant="neutral">{{ $customer->worksites_count }} {{ Str::plural('site', $customer->worksites_count) }}</x-ui.badge>
                                <span class="block text-[11px] text-slate-400 mt-1">{{ $customer->created_at?->timezone(config('app.timezone'))->format('d M Y') }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 6. Technician Availability Summary --}}
        <x-ui.card title="Technician Availability Summary" subtitle="Live duty status & today's shift/leave overview">
            @php
                $avail = $sections['technician_availability'];
                $duty = $avail['duty_counts'];
            @endphp

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-100">
                    <p class="text-[11px] font-medium text-emerald-700">Available</p>
                    <p class="text-xl font-bold text-emerald-900 mt-0.5">{{ $duty['available'] }}</p>
                </div>
                <div class="p-3 rounded-xl bg-brand-50/70 border border-brand-100">
                    <p class="text-[11px] font-medium text-brand-700">Busy / On Job</p>
                    <p class="text-xl font-bold text-brand-900 mt-0.5">{{ $duty['busy'] }}</p>
                </div>
                <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-100">
                    <p class="text-[11px] font-medium text-amber-700">On Break</p>
                    <p class="text-xl font-bold text-amber-900 mt-0.5">{{ $duty['on_break'] }}</p>
                </div>
                <div class="p-3 rounded-xl bg-slate-100/80 border border-slate-200">
                    <p class="text-[11px] font-medium text-slate-600">Off Duty</p>
                    <p class="text-xl font-bold text-slate-800 mt-0.5">{{ $duty['off_duty'] }}</p>
                </div>
                <div class="p-3 rounded-xl bg-navy-900 text-white">
                    <p class="text-[11px] font-medium text-slate-300">On Shift Today</p>
                    <p class="text-xl font-bold mt-0.5">{{ $avail['scheduled_on_shift_today'] }}</p>
                </div>
                <div class="p-3 rounded-xl bg-rose-50/70 border border-rose-100">
                    <p class="text-[11px] font-medium text-rose-700">On Leave Today</p>
                    <p class="text-xl font-bold text-rose-900 mt-0.5">{{ $avail['on_leave_today'] }}</p>
                </div>
            </div>

            @if ($avail['available_technicians']->isNotEmpty())
                <div class="mt-4 pt-4 border-t border-slate-100 space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ready for Dispatch</p>
                    @foreach ($avail['available_technicians'] as $readyTech)
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-navy-900">{{ $readyTech->user?->name }} <span class="text-xs text-slate-500">({{ $readyTech->district?->name }})</span></span>
                            <x-ui.badge variant="success" dot>Available</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>
    </div>
</div>
