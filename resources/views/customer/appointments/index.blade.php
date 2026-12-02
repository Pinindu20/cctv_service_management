<x-layouts.app title="Appointment History" subtitle="Review technician appointment proposals and confirmed service visits (Asia/Colombo)">
    @php $tz = config('app.timezone', 'Asia/Colombo'); @endphp

    <div data-ajax-links class="space-y-6">
        @if (!empty($pendingProposals) && $pendingProposals->isNotEmpty())
            <x-ui.card title="Pending Appointment Proposals Awaiting Your Approval" subtitle="Confirm a proposed slot or request rescheduling with a reason">
                <div class="space-y-4">
                    @foreach ($pendingProposals as $proposal)
                        <div class="rounded-xl border border-amber-200 bg-amber-50/40 p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('customer.complaints.show', $proposal->complaint) }}" class="font-mono text-xs font-bold text-brand-700 hover:underline">
                                            {{ $proposal->complaint?->complaint_number }}
                                        </a>
                                        <x-ui.badge variant="amber">Attempt {{ $proposal->attempt_number }} of 3</x-ui.badge>
                                    </div>
                                    <p class="text-sm font-semibold text-navy-900 mt-1">
                                        {{ $proposal->proposed_start_at?->timezone($tz)->format('l, d M Y · h:i A') }} &ndash;
                                        {{ $proposal->proposed_end_at?->timezone($tz)->format('h:i A') }}
                                        ({{ $proposal->estimated_duration_minutes }} mins)
                                    </p>
                                    <p class="text-xs text-slate-600 mt-1">
                                        Technician: {{ $proposal->technician?->user?->name }} ({{ $proposal->technician?->position?->name ?? 'Technician' }}) &middot;
                                        Worksite: {{ $proposal->complaint?->worksite?->site_name }}
                                    </p>
                                    <p class="text-xs text-slate-700 mt-2"><span class="font-semibold">Work Plan:</span> {{ $proposal->work_plan }}</p>
                                    @if ($proposal->additional_notes)
                                        <p class="text-xs text-slate-600 mt-0.5"><span class="font-semibold">Notes:</span> {{ $proposal->additional_notes }}</p>
                                    @endif
                                </div>

                                <form method="POST" action="{{ route('customer.proposals.accept', $proposal) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="primary" size="sm" icon="check-circle-2">Accept Appointment</x-ui.button>
                                </form>
                            </div>

                            <form method="POST" action="{{ route('customer.proposals.reject', $proposal) }}" class="flex flex-wrap items-end gap-3 pt-3 border-t border-amber-200/70">
                                @csrf
                                <div class="flex-1 min-w-60">
                                    <x-ui.input label="Need a different time? Provide reschedule reason" name="reason" placeholder="e.g. Site is unavailable on Tuesday afternoon, please suggest Wednesday morning" required />
                                </div>
                                <x-ui.button type="submit" variant="danger" size="md" icon="calendar-x">Request Rescheduling</x-ui.button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        @if ($appointments->isEmpty())
            <x-ui.empty-state icon="calendar-clock" title="No Appointments Yet" description="Scheduled and past technician service visits will appear here." />
        @else
            <x-ui.table title="Service Visits" subtitle="{{ $appointments->total() }} appointments">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Visit</th>
                        <th class="px-5 py-3">Worksite</th>
                        <th class="px-5 py-3">Technician</th>
                        <th class="px-5 py-3">Scheduled Time</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Report</th>
                    </tr>
                </x-slot:head>
                @foreach ($appointments as $visit)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <p class="font-mono text-xs font-semibold text-brand-700">{{ $visit->visit_number }}</p>
                            @if ($visit->complaint)
                                <a href="{{ route('customer.complaints.show', $visit->complaint) }}" class="text-xs text-slate-500 hover:underline">{{ $visit->complaint->complaint_number }}</a>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-sm">{{ $visit->worksite?->site_name }}</td>
                        <td class="px-5 py-3.5 text-sm">{{ $visit->technician?->user?->name ?? '—' }}</td>
                        <td class="px-5 py-3.5 text-xs text-slate-600">
                            {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                            {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-600">
                            {{ $visit->report ? $visit->report->report_number.' ('.$visit->report->resolution_outcome.')' : '—' }}
                        </td>
                    </tr>
                @endforeach
                <x-slot:pagination>
                    {{ $appointments->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
