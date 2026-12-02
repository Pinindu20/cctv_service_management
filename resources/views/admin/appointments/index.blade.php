<x-layouts.app title="Appointment Calendar & Scheduling" subtitle="Coordinate technician visits, customer approvals, escalations, and schedules (Asia/Colombo)">
    @php
        $tz = config('app.timezone', 'Asia/Colombo');
        $prevMonth = $monthStart->copy()->subMonth()->format('Y-m');
        $nextMonth = $monthStart->copy()->addMonth()->format('Y-m');
        $startDayOfWeek = $monthStart->dayOfWeekIso; // 1 (Mon) .. 7 (Sun)
        $daysInMonth = $monthStart->daysInMonth;
    @endphp

    <div data-ajax-links class="space-y-6">
        {{-- Top Summary Strip --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-ui.stat-card label="Upcoming Jobs" :value="$summary['upcoming']" icon="calendar-clock" tone="brand" />
            <x-ui.stat-card label="Pending Customer Approvals" :value="$summary['pending_approvals']" icon="clock" tone="amber" />
            <x-ui.stat-card label="Admin Review Required" :value="$summary['admin_review']" icon="alert-triangle" tone="rose" />
            <x-ui.stat-card label="Cancelled Appointments" :value="$summary['cancelled']" icon="x-circle" tone="navy" />
        </div>

        {{-- Filters & Month Switcher --}}
        <x-ui.card>
            <form method="GET" action="{{ route('admin.appointments.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <x-ui.input label="Calendar Month" name="month" type="month" :value="$filters['month']" />

                <x-ui.select
                    label="Technician"
                    name="technician_id"
                    :options="$technicians->mapWithKeys(fn ($t) => [$t->id => ($t->user?->name.' ('.$t->employee_code.')')])->all()"
                    :selected="$filters['technician_id']"
                    placeholder="All technicians"
                />

                <x-ui.select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($c) => [$c->id => ($c->customer_code.' — '.$c->user?->name)])->all()"
                    :selected="$filters['customer_id']"
                    placeholder="All customers"
                />

                <x-ui.select
                    label="Visit Scope"
                    name="view_filter"
                    :options="[
                        'all' => 'All Appointments',
                        'upcoming' => 'Upcoming Jobs Only',
                        'cancelled' => 'Cancelled Appointments',
                    ]"
                    :selected="$filters['view_filter']"
                />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter">Apply</x-ui.button>
                    <x-ui.button :href="route('admin.appointments.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Admin Review Required Escalations --}}
        @if ($adminReviewComplaints->isNotEmpty())
            <x-ui.card title="Escalated Scheduling Interventions (Admin Review Required)" subtitle="Complaints escalated after 3 rejected appointment proposals or manual review flags">
                <div class="space-y-4">
                    @foreach ($adminReviewComplaints as $escComplaint)
                        <div class="rounded-xl border border-rose-200 bg-rose-50/40 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <a href="{{ route('admin.complaints.show', $escComplaint) }}" class="font-mono text-xs font-bold text-brand-700 hover:underline">
                                        {{ $escComplaint->complaint_number }}
                                    </a>
                                    <span class="font-semibold text-sm text-navy-900 ml-2">{{ $escComplaint->title }}</span>
                                    <p class="text-xs text-slate-600 mt-0.5">
                                        Customer: {{ $escComplaint->customer?->user?->name }} &middot; Worksite: {{ $escComplaint->worksite?->site_name }} &middot;
                                        Proposals Made: {{ $escComplaint->appointmentProposals->where('is_admin_intervention', false)->count() }} / 3
                                    </p>
                                </div>
                                <x-ui.button :href="route('admin.complaints.show', $escComplaint)" size="xs" variant="outline">
                                    Open Ticket
                                </x-ui.button>
                            </div>

                            <form method="POST" action="{{ route('admin.appointments.schedule', $escComplaint) }}" class="grid grid-cols-1 md:grid-cols-6 gap-3 pt-2 border-t border-rose-200/70">
                                @csrf
                                <div class="md:col-span-2">
                                    <x-ui.select
                                        label="Technician"
                                        name="technician_id"
                                        :options="$technicians->mapWithKeys(fn ($t) => [$t->id => ($t->user?->name.' ('.$t->employee_code.')')])->all()"
                                        :selected="$escComplaint->activeAssignment?->technician_id"
                                        required
                                    />
                                </div>
                                <x-ui.input label="Date" name="appointment_date" type="date" :value="now($tz)->addDay()->toDateString()" required />
                                <x-ui.input label="Start Time" name="start_time" type="time" value="09:00" required />
                                <x-ui.input label="End Time" name="end_time" type="time" value="11:00" required />
                                <div class="flex items-end">
                                    <x-ui.button type="submit" variant="primary" size="md" class="w-full justify-center">Confirm Schedule</x-ui.button>
                                </div>
                                <div class="md:col-span-6">
                                    <x-ui.input label="Admin Resolution Work Plan" name="work_plan" value="Confirmed field visit schedule following admin review" required />
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        {{-- Monthly Calendar Grid (Asia/Colombo) --}}
        <x-ui.card>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-base font-bold text-navy-900">{{ $monthStart->format('F Y') }} (Asia/Colombo)</h2>
                    <p class="text-xs text-slate-500">Green/Blue badges show confirmed Service Visits; Amber badges show proposals awaiting customer approval.</p>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button :href="route('admin.appointments.index', array_merge(request()->except('month'), ['month' => $prevMonth]))" size="xs" variant="outline" icon="chevron-left">
                        Prev
                    </x-ui.button>
                    <x-ui.button :href="route('admin.appointments.index', array_merge(request()->except('month'), ['month' => now($tz)->format('Y-m')]))" size="xs" variant="outline">
                        Current Month
                    </x-ui.button>
                    <x-ui.button :href="route('admin.appointments.index', array_merge(request()->except('month'), ['month' => $nextMonth]))" size="xs" variant="outline" icon="chevron-right">
                        Next
                    </x-ui.button>
                </div>
            </div>

            <div class="grid grid-cols-7 gap-px bg-slate-200 rounded-xl overflow-hidden border border-slate-200">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <div class="bg-slate-50 px-2.5 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 text-center">
                        {{ $weekday }}
                    </div>
                @endforeach

                @for ($blank = 1; $blank < $startDayOfWeek; $blank++)
                    <div class="bg-slate-50/50 min-h-24 p-2"></div>
                @endfor

                @for ($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $currentDate = $monthStart->copy()->day($day)->toDateString();
                        $dayEvents = $eventsByDate[$currentDate] ?? [];
                        $isToday = $currentDate === now($tz)->toDateString();
                    @endphp
                    <div @class([
                        'bg-white min-h-24 p-2 space-y-1',
                        'ring-2 ring-inset ring-brand-500 bg-brand-50/20' => $isToday,
                    ])>
                        <div class="flex items-center justify-between">
                            <span @class([
                                'text-xs font-semibold',
                                'text-brand-700' => $isToday,
                                'text-slate-700' => ! $isToday,
                            ])>{{ $day }}</span>
                            @if ($dayEvents !== [])
                                <span class="text-[10px] font-semibold text-slate-400">{{ count($dayEvents) }}</span>
                            @endif
                        </div>

                        <div class="space-y-1">
                            @foreach (array_slice($dayEvents, 0, 3) as $ev)
                                @if ($ev['kind'] === 'visit')
                                    @php $v = $ev['visit']; @endphp
                                    <a
                                        href="{{ $v->complaint ? route('admin.complaints.show', $v->complaint) : '#' }}"
                                        @class([
                                            'block rounded px-1.5 py-1 text-[10px] leading-tight font-medium truncate',
                                            'bg-rose-50 text-rose-800 border border-rose-200' => $v->status === \App\Enums\ServiceVisitStatus::Cancelled,
                                            'bg-emerald-50 text-emerald-800 border border-emerald-200' => $v->status === \App\Enums\ServiceVisitStatus::Completed,
                                            'bg-brand-50 text-brand-800 border border-brand-200' => ! in_array($v->status, [\App\Enums\ServiceVisitStatus::Cancelled, \App\Enums\ServiceVisitStatus::Completed], true),
                                        ])
                                    >
                                        {{ $v->scheduled_start_at?->timezone($tz)->format('H:i') }} {{ $v->technician?->user?->name }} ({{ $v->visit_number }})
                                    </a>
                                @else
                                    @php $p = $ev['proposal']; @endphp
                                    <a
                                        href="{{ route('admin.complaints.show', $p->complaint) }}"
                                        class="block rounded px-1.5 py-1 text-[10px] leading-tight font-medium truncate bg-amber-50 text-amber-800 border border-amber-200"
                                    >
                                        {{ $p->proposed_start_at?->timezone($tz)->format('H:i') }} Pending #{{ $p->attempt_number }} ({{ $p->technician?->user?->name }})
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endfor
            </div>
        </x-ui.card>

        {{-- Pending Customer Approvals --}}
        <x-ui.table title="Pending Customer Approvals" subtitle="{{ $pendingProposals->count() }} awaiting customer response">
            <x-slot:head>
                <tr>
                    <th class="px-5 py-3">Complaint</th>
                    <th class="px-5 py-3">Attempt</th>
                    <th class="px-5 py-3">Technician</th>
                    <th class="px-5 py-3">Proposed Slot (Asia/Colombo)</th>
                    <th class="px-5 py-3">Work Plan</th>
                    <th class="px-5 py-3 text-right">Action</th>
                </tr>
            </x-slot:head>
            @forelse ($pendingProposals as $proposal)
                <tr class="hover:bg-slate-50/80">
                    <td class="px-5 py-3.5 text-xs">
                        <a href="{{ route('admin.complaints.show', $proposal->complaint) }}" class="font-mono font-semibold text-brand-700 hover:underline">
                            {{ $proposal->complaint?->complaint_number }}
                        </a>
                        <p class="font-medium text-navy-900">{{ $proposal->complaint?->customer?->user?->name }}</p>
                        <p class="text-slate-500">{{ $proposal->complaint?->worksite?->site_name }}</p>
                    </td>
                    <td class="px-5 py-3.5">
                        <x-ui.badge variant="amber">Attempt {{ $proposal->attempt_number }} / 3</x-ui.badge>
                    </td>
                    <td class="px-5 py-3.5 text-xs font-medium text-navy-900">{{ $proposal->technician?->user?->name }}</td>
                    <td class="px-5 py-3.5 text-xs text-slate-700">
                        {{ $proposal->proposed_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                        {{ $proposal->proposed_end_at?->timezone($tz)->format('h:i A') }}
                        ({{ $proposal->estimated_duration_minutes }}m)
                    </td>
                    <td class="px-5 py-3.5 text-xs text-slate-600 max-w-xs truncate">{{ $proposal->work_plan }}</td>
                    <td class="px-5 py-3.5 text-right">
                        <x-ui.button :href="route('admin.complaints.show', $proposal->complaint)" size="xs" variant="outline">Manage</x-ui.button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-5 py-6 text-center text-xs text-slate-500">No appointment proposals currently pending customer approval.</td>
                </tr>
            @endforelse
        </x-ui.table>

        {{-- Confirmed / Filtered Appointments List --}}
        <x-ui.table title="Appointments & Service Visits" subtitle="{{ $visits->count() }} matching visits">
            <x-slot:head>
                <tr>
                    <th class="px-5 py-3">Visit #</th>
                    <th class="px-5 py-3">Complaint &amp; Customer</th>
                    <th class="px-5 py-3">Technician</th>
                    <th class="px-5 py-3">Scheduled Window (Asia/Colombo)</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </x-slot:head>
            @forelse ($visits as $visit)
                <tr class="hover:bg-slate-50/80">
                    <td class="px-5 py-3.5 font-mono text-xs font-semibold text-brand-700">
                        {{ $visit->visit_number }}
                    </td>
                    <td class="px-5 py-3.5 text-xs">
                        @if ($visit->complaint)
                            <a href="{{ route('admin.complaints.show', $visit->complaint) }}" class="font-mono font-semibold text-brand-700 hover:underline">
                                {{ $visit->complaint->complaint_number }}
                            </a>
                        @endif
                        <p class="font-medium text-navy-900">{{ $visit->complaint?->customer?->user?->name ?? 'Customer' }}</p>
                        <p class="text-slate-500">{{ $visit->worksite?->site_name }}</p>
                    </td>
                    <td class="px-5 py-3.5 text-xs font-medium text-navy-900">
                        {{ $visit->technician?->user?->name }}
                    </td>
                    <td class="px-5 py-3.5 text-xs text-slate-700">
                        {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                        {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                    </td>
                    <td class="px-5 py-3.5">
                        <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                        @if ($visit->cancellation_reason)
                            <p class="text-[11px] text-rose-600 mt-1">{{ $visit->cancellation_reason }}</p>
                        @endif
                    </td>
                    <td class="px-5 py-3.5 text-right">
                        @if (in_array($visit->status, [\App\Enums\ServiceVisitStatus::Scheduled, \App\Enums\ServiceVisitStatus::EnRoute], true))
                            <form method="POST" action="{{ route('admin.appointments.cancel', $visit) }}" class="inline-flex items-center gap-1.5">
                                @csrf
                                <input type="hidden" name="reason" value="Cancelled by dispatch admin">
                                <x-ui.button type="submit" size="xs" variant="danger" onclick="return confirm('Cancel this scheduled appointment?');">
                                    Cancel
                                </x-ui.button>
                            </form>
                        @else
                            <span class="text-xs text-slate-400">&mdash;</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-5 py-6 text-center text-xs text-slate-500">No appointments match the selected filters.</td>
                </tr>
            @endforelse
        </x-ui.table>
    </div>
</x-layouts.app>
