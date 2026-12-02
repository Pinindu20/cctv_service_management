<x-layouts.app title="My Appointments & Proposals" subtitle="Confirmed customer visits and pending appointment approvals (Asia/Colombo)">
    @php $tz = config('app.timezone', 'Asia/Colombo'); @endphp

    <div data-ajax-links class="space-y-6">
        @if ($pendingProposals->isNotEmpty())
            <x-ui.table title="Pending Customer Approval" subtitle="{{ $pendingProposals->count() }} awaiting customer response">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Complaint</th>
                        <th class="px-5 py-3">Attempt</th>
                        <th class="px-5 py-3">Customer &amp; Worksite</th>
                        <th class="px-5 py-3">Proposed Slot</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </x-slot:head>
                @foreach ($pendingProposals as $proposal)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5 font-mono text-xs font-semibold text-brand-700">{{ $proposal->complaint?->complaint_number }}</td>
                        <td class="px-5 py-3.5"><x-ui.badge variant="amber">Attempt {{ $proposal->attempt_number }} / 3</x-ui.badge></td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-navy-900">{{ $proposal->complaint?->customer?->user?->name }}</p>
                            <p class="text-slate-500">{{ $proposal->complaint?->worksite?->site_name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-700">
                            {{ $proposal->proposed_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                            {{ $proposal->proposed_end_at?->timezone($tz)->format('h:i A') }}
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <x-ui.button :href="route('technician.complaints.show', $proposal->complaint)" size="xs" variant="outline">View Ticket</x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif

        @if ($visits->isEmpty())
            <x-ui.empty-state icon="calendar-clock" title="No Confirmed Appointments" description="Confirmed customer visits will appear here once approved." />
        @else
            <x-ui.table title="Confirmed Service Visits" subtitle="{{ $visits->total() }} visits">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Visit #</th>
                        <th class="px-5 py-3">Complaint</th>
                        <th class="px-5 py-3">Worksite</th>
                        <th class="px-5 py-3">Scheduled Slot</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </x-slot:head>
                @foreach ($visits as $visit)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5 font-mono text-xs font-semibold text-brand-700">{{ $visit->visit_number }}</td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-mono font-semibold text-navy-900">{{ $visit->complaint?->complaint_number }}</p>
                            <p class="text-slate-500">{{ $visit->complaint?->customer?->user?->name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-navy-900">{{ $visit->worksite?->site_name }}</p>
                            <p class="text-slate-500">{{ $visit->worksite?->district?->name }} / {{ $visit->worksite?->town?->name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-700">
                            {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                            {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button :href="route('technician.visits.show', $visit)" size="xs" variant="primary" icon="wrench">
                                    {{ $visit->report ? 'View Report' : 'Execute Job' }}
                                </x-ui.button>
                                @if ($visit->complaint)
                                    <x-ui.button :href="route('technician.complaints.show', $visit->complaint)" size="xs" variant="outline">Ticket</x-ui.button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                <x-slot:pagination>{{ $visits->links() }}</x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
