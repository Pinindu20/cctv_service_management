@php
    $tz = config('app.timezone', 'Asia/Colombo');
    $queryParams = request()->query();
@endphp

<x-layouts.app title="Analytics & Reporting" subtitle="Customer trends, technician KPIs, business volume, SLA adherence, and scheduled exports">
    <x-slot:headerActions>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('admin.analytics.export.pdf', $queryParams)" variant="outline" size="sm" icon="file-text">
                Export PDF
            </x-ui.button>
            <x-ui.button :href="route('admin.analytics.export.excel', $queryParams)" variant="primary" size="sm" icon="file-spreadsheet">
                Export Excel (.xlsx)
            </x-ui.button>
        </div>
    </x-slot:headerActions>

    {{-- Multi-Dimension Filter Panel --}}
    <x-ui.card title="Report Filters" subtitle="Filter analytics charts, KPIs, customer/technician breakdowns, and exports" class="mb-6">
        <form method="GET" action="{{ route('admin.analytics.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div>
                <label for="date_from" class="block text-xs font-medium text-slate-600 mb-1">Date From</label>
                <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
            </div>

            <div>
                <label for="date_to" class="block text-xs font-medium text-slate-600 mb-1">Date To</label>
                <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
            </div>

            <div>
                <label for="customer_id" class="block text-xs font-medium text-slate-600 mb-1">Customer</label>
                <select id="customer_id" name="customer_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Customers</option>
                    @foreach ($filterOptions['customers'] as $customer)
                        <option value="{{ $customer->id }}" @selected(($filters['customer_id'] ?? '') == $customer->id)>
                            {{ $customer->user?->name }} ({{ $customer->customer_code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="technician_id" class="block text-xs font-medium text-slate-600 mb-1">Technician</label>
                <select id="technician_id" name="technician_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Technicians</option>
                    @foreach ($filterOptions['technicians'] as $technician)
                        <option value="{{ $technician->id }}" @selected(($filters['technician_id'] ?? '') == $technician->id)>
                            {{ $technician->user?->name }} ({{ $technician->employee_code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="district_id" class="block text-xs font-medium text-slate-600 mb-1">District</label>
                <select id="district_id" name="district_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Districts</option>
                    @foreach ($filterOptions['districts'] as $district)
                        <option value="{{ $district->id }}" @selected(($filters['district_id'] ?? '') == $district->id)>
                            {{ $district->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="town_id" class="block text-xs font-medium text-slate-600 mb-1">Town</label>
                <select id="town_id" name="town_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Towns</option>
                    @foreach ($filterOptions['towns'] as $town)
                        <option value="{{ $town->id }}" data-district="{{ $town->district_id }}" @selected(($filters['town_id'] ?? '') == $town->id)>
                            {{ $town->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="category_id" class="block text-xs font-medium text-slate-600 mb-1">Category</label>
                <select id="category_id" name="category_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Categories</option>
                    @foreach ($filterOptions['categories'] as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="priority_id" class="block text-xs font-medium text-slate-600 mb-1">Priority</label>
                <select id="priority_id" name="priority_id" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Priorities</option>
                    @foreach ($filterOptions['priorities'] as $priority)
                        <option value="{{ $priority->id }}" @selected(($filters['priority_id'] ?? '') == $priority->id)>
                            {{ $priority->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="status" class="block text-xs font-medium text-slate-600 mb-1">Complaint Status</label>
                <select id="status" name="status" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none">
                    <option value="">All Statuses</option>
                    @foreach ($filterOptions['statuses'] as $statusCase)
                        <option value="{{ $statusCase->value }}" @selected(($filters['status'] ?? '') === $statusCase->value)>
                            {{ $statusCase->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <x-ui.button type="submit" variant="primary" size="sm" icon="filter" class="flex-1 justify-center">
                    Apply Filters
                </x-ui.button>
                <x-ui.button :href="route('admin.analytics.index')" variant="outline" size="sm">
                    Reset
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>

    {{-- Business KPIs --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-4 mb-6">
        <x-ui.stat-card label="Total Complaints" :value="$summary['total_complaints']" icon="ticket" tone="navy" />
        <x-ui.stat-card label="Completed" :value="$summary['completed_complaints']" icon="check-circle-2" tone="emerald" />
        <x-ui.stat-card label="Pending" :value="$summary['pending_complaints']" icon="clock" tone="amber" />
        <x-ui.stat-card label="Repeated" :value="$summary['repeated_complaints']" icon="repeat" tone="rose" />
        <x-ui.stat-card label="SLA Breaches" :value="$summary['sla_breaches']" icon="alert-triangle" tone="rose" />
        <x-ui.stat-card label="Avg Resolution" :value="$summary['avg_resolution_hours'].'h'" icon="timer" tone="brand" />
        <x-ui.stat-card label="Preventive Maint." :value="$summary['preventive_maintenance']['completion_rate'].'%'" icon="shield-check" tone="emerald"
            :helper="$summary['preventive_maintenance']['completed'].' / '.$summary['preventive_maintenance']['total'].' completed'" />
    </div>

    {{-- Business & Customer Trend Charts --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <x-ui.card title="Daily Complaints (14 Days)" subtitle="Daily complaint volume up to selected end date">
            <div class="h-64 relative"><canvas id="chart-analytics-daily"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Weekly Complaints (8 Weeks)" subtitle="Week-over-week intake trajectory">
            <div class="h-64 relative"><canvas id="chart-analytics-weekly"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Monthly Complaints (6 Months)" subtitle="Monthly aggregate service demand">
            <div class="h-64 relative"><canvas id="chart-analytics-monthly"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Category-wise Complaints" subtitle="Distribution across CCTV & Network domains">
            <div class="h-64 relative"><canvas id="chart-analytics-category"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Priority-wise Complaints" subtitle="Breakdown by urgency SLA tier">
            <div class="h-64 relative"><canvas id="chart-analytics-priority"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Customer Registration Trends" subtitle="New customer onboardings over last 6 months">
            <div class="h-64 relative"><canvas id="chart-analytics-customer-registrations"></canvas></div>
        </x-ui.card>
    </div>

    {{-- Geographic & Technician Performance Charts --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <x-ui.card title="District-wise Complaints" subtitle="Top service districts by complaint count">
            <div class="h-72 relative"><canvas id="chart-analytics-district"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Town-wise Complaints" subtitle="Highest volume towns & municipalities">
            <div class="h-72 relative"><canvas id="chart-analytics-town"></canvas></div>
        </x-ui.card>

        <x-ui.card title="Technician Monthly Performance" subtitle="Completed field visits (last 6 months)">
            <div class="h-72 relative"><canvas id="chart-analytics-tech-monthly"></canvas></div>
        </x-ui.card>
    </div>

    {{-- Technician Analytics & Workload Table --}}
    <x-ui.card title="Technician Analytics & Workload" subtitle="Assigned vs completed jobs, average resolution, appointment acceptance/rejection rates, and customer ratings" class="mb-6">
        <div class="overflow-x-auto -mx-5">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Technician</th>
                        <th class="px-4 py-3 font-semibold">Position</th>
                        <th class="px-4 py-3 font-semibold text-right">Assigned</th>
                        <th class="px-4 py-3 font-semibold text-right">Completed</th>
                        <th class="px-4 py-3 font-semibold text-right">Pending</th>
                        <th class="px-4 py-3 font-semibold text-right">Active Workload</th>
                        <th class="px-4 py-3 font-semibold text-right">Avg Resolution</th>
                        <th class="px-4 py-3 font-semibold text-right">Accept %</th>
                        <th class="px-4 py-3 font-semibold text-right">Reject %</th>
                        <th class="px-5 py-3 font-semibold text-right">Customer Rating</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($technicianAnalytics as $tech)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-3">
                                <div class="font-semibold text-navy-900">{{ $tech['name'] }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $tech['employee_code'] }} &middot; {{ $tech['duty_status'] }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $tech['position'] }}</td>
                            <td class="px-4 py-3 text-right font-medium text-navy-900">{{ $tech['total_assigned_jobs'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700">{{ $tech['completed_jobs'] }}</td>
                            <td class="px-4 py-3 text-right font-medium text-amber-700">{{ $tech['pending_jobs'] }}</td>
                            <td class="px-4 py-3 text-right">{{ $tech['active_workload_visits'] }}</td>
                            <td class="px-4 py-3 text-right">{{ $tech['avg_resolution_hours'] }}h</td>
                            <td class="px-4 py-3 text-right text-emerald-700 font-medium">{{ $tech['acceptance_rate'] }}%</td>
                            <td class="px-4 py-3 text-right text-rose-700 font-medium">{{ $tech['rejection_rate'] }}%</td>
                            <td class="px-5 py-3 text-right">
                                @if ($tech['avg_rating'] !== null)
                                    <span class="font-semibold text-amber-600">{{ number_format($tech['avg_rating'], 2) }}/5</span>
                                    <span class="text-slate-400">({{ $tech['rating_count'] }})</span>
                                @else
                                    <span class="text-slate-400">No ratings</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-5 py-6 text-center text-slate-500">No approved technicians found matching the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($technicianAnalytics->hasPages())
            <div class="mt-4 pt-3 border-t border-slate-100">{{ $technicianAnalytics->links() }}</div>
        @endif
    </x-ui.card>

    {{-- Customer Analytics Table --}}
    <x-ui.card title="Customer Analytics" subtitle="Total, completed, pending, and repeated complaints per customer" class="mb-6">
        <div class="overflow-x-auto -mx-5">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Code</th>
                        <th class="px-4 py-3 font-semibold">Customer</th>
                        <th class="px-4 py-3 font-semibold">Email</th>
                        <th class="px-4 py-3 font-semibold text-right">Total Complaints</th>
                        <th class="px-4 py-3 font-semibold text-right">Completed</th>
                        <th class="px-4 py-3 font-semibold text-right">Pending</th>
                        <th class="px-5 py-3 font-semibold text-right">Repeated</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($customersAnalytics as $cust)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-3 font-mono font-semibold text-brand-700">{{ $cust->customer_code }}</td>
                            <td class="px-4 py-3 font-medium text-navy-900">{{ $cust->customer_name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $cust->customer_email }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-navy-900">{{ (int) $cust->total_complaints }}</td>
                            <td class="px-4 py-3 text-right text-emerald-700 font-medium">{{ (int) $cust->completed_complaints }}</td>
                            <td class="px-4 py-3 text-right text-amber-700 font-medium">{{ (int) $cust->pending_complaints }}</td>
                            <td class="px-5 py-3 text-right text-rose-700 font-semibold">{{ (int) $cust->repeated_complaints }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-6 text-center text-slate-500">No customer analytics records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($customersAnalytics->hasPages())
            <div class="mt-4 pt-3 border-t border-slate-100">{{ $customersAnalytics->links() }}</div>
        @endif
    </x-ui.card>

    {{-- Worksite & Equipment Failure History Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <x-ui.card title="Worksite-wise Complaint History" subtitle="Incident density across customer sites">
            <div class="overflow-x-auto -mx-5">
                <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Worksite</th>
                            <th class="px-4 py-3 font-semibold">District / Town</th>
                            <th class="px-4 py-3 font-semibold text-right">Total</th>
                            <th class="px-4 py-3 font-semibold text-right">Completed</th>
                            <th class="px-5 py-3 font-semibold text-right">Pending</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($worksitesHistory as $site)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3">
                                    <div class="font-medium text-navy-900">{{ $site->site_name }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $site->customer_name }} &middot; {{ $site->site_code }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $site->district_name }}{{ $site->town_name ? ' / '.$site->town_name : '' }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ (int) $site->total_complaints }}</td>
                                <td class="px-4 py-3 text-right text-emerald-700">{{ (int) $site->completed_complaints }}</td>
                                <td class="px-5 py-3 text-right text-amber-700">{{ (int) $site->pending_complaints }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-6 text-center text-slate-500">No worksite complaint history found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($worksitesHistory->hasPages())
                <div class="mt-4 pt-3 border-t border-slate-100">{{ $worksitesHistory->links() }}</div>
            @endif
        </x-ui.card>

        <x-ui.card title="Equipment Failure History" subtitle="Registered CCTV & network assets ranked by failure count">
            <div class="overflow-x-auto -mx-5">
                <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                    <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Asset Tag</th>
                            <th class="px-4 py-3 font-semibold">Equipment</th>
                            <th class="px-4 py-3 font-semibold">Worksite</th>
                            <th class="px-5 py-3 font-semibold text-right">Failures</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($equipmentHistory as $asset)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-5 py-3 font-mono font-semibold text-brand-700">{{ $asset->asset_tag }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-navy-900">{{ $asset->asset_type }}</div>
                                    <div class="text-[11px] text-slate-500">{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: 'Generic' }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $asset->worksite_name }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-rose-700">{{ (int) $asset->failure_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-6 text-center text-slate-500">No equipment failure records found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($equipmentHistory->hasPages())
                <div class="mt-4 pt-3 border-t border-slate-100">{{ $equipmentHistory->links() }}</div>
            @endif
        </x-ui.card>
    </div>

    {{-- Filtered Complaints Drilldown Table --}}
    <x-ui.card title="Filtered Complaints Drilldown" subtitle="Paginated list of complaints matching active report filters">
        <div class="overflow-x-auto -mx-5">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Complaint #</th>
                        <th class="px-4 py-3 font-semibold">Title &amp; Customer</th>
                        <th class="px-4 py-3 font-semibold">Location</th>
                        <th class="px-4 py-3 font-semibold">Category &amp; Priority</th>
                        <th class="px-4 py-3 font-semibold">Technician</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-5 py-3 font-semibold text-right">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($filteredComplaints as $complaint)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-3 font-mono font-semibold text-brand-700">
                                <a href="{{ route('admin.complaints.show', $complaint) }}" class="hover:underline">{{ $complaint->complaint_number }}</a>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-navy-900">{{ $complaint->title }}</div>
                                <div class="text-[11px] text-slate-500">{{ $complaint->customer?->user?->name }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">
                                <div>{{ $complaint->worksite?->site_name }}</div>
                                <div class="text-[11px] text-slate-400">{{ $complaint->worksite?->district?->name }}{{ $complaint->worksite?->town ? ' / '.$complaint->worksite->town->name : '' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-slate-700">{{ $complaint->category?->name }}</div>
                                <div class="text-[11px] font-medium" style="color: {{ $complaint->priority?->color_hex ?? '#475569' }}">{{ $complaint->priority?->name }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $complaint->activeAssignment?->technician?->user?->name ?? 'Unassigned' }}</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$complaint->current_status->badgeVariant()">{{ $complaint->current_status->label() }}</x-ui.badge>
                            </td>
                            <td class="px-5 py-3 text-right text-slate-500">{{ $complaint->created_at?->timezone($tz)->format('d M Y, h:i A') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-6 text-center text-slate-500">No complaints matched the active filter criteria.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($filteredComplaints->hasPages())
            <div class="mt-4 pt-3 border-t border-slate-100">{{ $filteredComplaints->links() }}</div>
        @endif
    </x-ui.card>

    <script id="admin-analytics-charts-data" type="application/json">@json(['charts' => $charts, 'technician_monthly' => $technicianMonthly])</script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const districtSelect = document.getElementById('district_id');
            const townSelect = document.getElementById('town_id');
            if (!districtSelect || !townSelect) return;

            const syncTowns = () => {
                const selectedDistrict = districtSelect.value;
                Array.from(townSelect.options).forEach((option) => {
                    if (!option.value) return;
                    const matches = !selectedDistrict || option.dataset.district === selectedDistrict;
                    option.hidden = !matches;
                    if (!matches && option.selected) {
                        townSelect.value = '';
                    }
                });
            };

            districtSelect.addEventListener('change', syncTowns);
            syncTowns();
        });
    </script>
</x-layouts.app>
