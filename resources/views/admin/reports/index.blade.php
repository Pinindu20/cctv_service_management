<x-layouts.app title="Maintenance & Service Reports" subtitle="Inspect completed field reports, used materials, before/after photographs, and downloadable PDFs">
    @php $tz = config('app.timezone', 'Asia/Colombo'); @endphp

    <div class="space-y-6">
        <x-ui.card>
            <form method="GET" action="{{ route('admin.reports.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <x-ui.input label="Search" name="search" :value="$filters['search']" placeholder="Report #, CMP #, site..." />

                <x-ui.select
                    label="Outcome"
                    name="outcome"
                    :options="[
                        'resolved' => 'Resolved',
                        'partially_resolved' => 'Partially Resolved',
                        'parts_required' => 'Parts Required',
                        'escalated' => 'Escalated',
                        'unresolvable' => 'Unresolvable',
                    ]"
                    :selected="$filters['outcome']"
                    placeholder="All outcomes"
                />

                <x-ui.select
                    label="Technician"
                    name="technician_id"
                    :options="$technicians->mapWithKeys(fn ($t) => [$t->id => ($t->user?->name.' ('.$t->employee_code.')')])->all()"
                    :selected="$filters['technician_id']"
                    placeholder="All technicians"
                />

                <x-ui.input label="From Date" name="date_from" type="date" :value="$filters['date_from']" />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter">Filter</x-ui.button>
                    <x-ui.button :href="route('admin.reports.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($reports->isEmpty())
            <x-ui.empty-state icon="clipboard-check" title="No Service Reports Found" description="Completed field maintenance reports will appear here once technicians submit them." />
        @else
            <x-ui.table title="Service Reports" subtitle="{{ $reports->total() }} submitted reports">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Report #</th>
                        <th class="px-5 py-3">Complaint &amp; Customer</th>
                        <th class="px-5 py-3">Technician</th>
                        <th class="px-5 py-3">Outcome</th>
                        <th class="px-5 py-3">Photos / Materials</th>
                        <th class="px-5 py-3">Submitted At</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>
                @foreach ($reports as $report)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5 font-mono text-xs font-bold text-brand-700">
                            <a href="{{ route('admin.reports.show', $report) }}" class="hover:underline">{{ $report->report_number }}</a>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-mono font-semibold text-navy-900">{{ $report->serviceVisit?->complaint?->complaint_number }}</p>
                            <p class="text-slate-600">
                                @if ($report->serviceVisit?->complaint?->customer)
                                    <a href="{{ route('admin.customers.outstanding', $report->serviceVisit->complaint->customer) }}" class="hover:text-brand-600 hover:underline font-medium text-navy-900">{{ $report->serviceVisit->complaint->customer->user?->name }}</a>
                                @else
                                    —
                                @endif
                                &middot; {{ $report->serviceVisit?->worksite?->site_name }}
                            </p>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-medium text-navy-900">{{ $report->technician_name_snapshot }}</td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$report->resolution_outcome === 'resolved' ? 'success' : 'amber'">
                                {{ ucwords(str_replace('_', ' ', $report->resolution_outcome)) }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-600">
                            {{ $report->attachments->count() }} photo(s) &middot; {{ $report->materials->count() }} material(s)
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-500">{{ $report->submitted_at?->timezone($tz)->format('d M Y, h:i A') }}</td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button :href="route('admin.reports.show', $report)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                <x-ui.button :href="route('admin.reports.pdf', $report)" size="xs" variant="primary" icon="file-down">PDF</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
                <x-slot:pagination>{{ $reports->links() }}</x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
