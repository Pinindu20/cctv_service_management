<x-layouts.app :title="$complaint->complaint_number.' — '.$complaint->title" subtitle="Complaint details, technician assignment, attachments, and lifecycle controls">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.complaints.index')" variant="outline" size="sm" icon="arrow-left">
            Back to Complaints
        </x-ui.button>
    </x-slot:headerActions>

    <div data-ajax-links class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content Column --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Overview Card --}}
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <span class="font-mono text-sm font-bold text-brand-700 bg-brand-50 px-2.5 py-1 rounded-lg">
                            {{ $complaint->complaint_number }}
                        </span>
                        <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>
                            {{ $complaint->current_status->label() }}
                        </x-ui.badge>
                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                            <span class="w-2 h-2 rounded-full" style="background-color: {{ $complaint->priority?->color_hex ?? '#64748b' }}"></span>
                            {{ $complaint->priority?->name }}
                        </span>
                    </div>
                    <span class="text-xs text-slate-500">
                        SLA Due: {{ $complaint->sla_due_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') ?? '—' }}
                    </span>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <h2 class="text-lg font-bold text-navy-900">{{ $complaint->title }}</h2>
                        @if (filled($complaint->description))
                            <p class="text-sm text-slate-700 whitespace-pre-line mt-2">{{ $complaint->description }}</p>
                        @endif
                    </div>

                    @if ($complaint->cancellation_reason)
                        <div class="rounded-lg bg-rose-50 border border-rose-200 px-4 py-3 text-xs text-rose-800">
                            <span class="font-semibold">Cancellation Reason:</span> {{ $complaint->cancellation_reason }}
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100 text-xs">
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Customer</p>
                            @if ($complaint->customer)
                                <a href="{{ route('admin.customers.outstanding', $complaint->customer) }}" class="text-sm font-semibold text-navy-900 hover:text-brand-600 hover:underline mt-0.5 inline-block">{{ $complaint->customer->user?->name }}</a>
                            @else
                                <p class="text-sm font-semibold text-navy-900 mt-0.5">—</p>
                            @endif
                            <p class="text-slate-600">{{ $complaint->customer?->customer_code }} &middot; {{ $complaint->customer?->user?->phone }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Worksite</p>
                            <p class="text-sm font-semibold text-navy-900 mt-0.5">{{ $complaint->worksite?->site_name }}</p>
                            <p class="text-slate-600">{{ $complaint->worksite?->address_line_1 }}</p>
                            <p class="text-slate-500">{{ $complaint->worksite?->district?->name }} / {{ $complaint->worksite?->town?->name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Category &amp; Service Type</p>
                            <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $complaint->category?->name }} &rarr; {{ $complaint->serviceType?->name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Related Equipment</p>
                            @if ($complaint->asset)
                                <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $complaint->asset->asset_tag }} ({{ $complaint->asset->asset_type }})</p>
                                <p class="text-slate-500">{{ $complaint->asset->brand }} {{ $complaint->asset->model }}</p>
                            @else
                                <p class="text-slate-400 italic mt-0.5">None specified</p>
                            @endif
                        </div>
                    </div>
                </div>
            </x-ui.card>

            {{-- Appointment Proposals & Confirmed Visits --}}
            <x-ui.card title="Appointment Proposals & Visits ({{ $complaint->appointmentProposals->count() }} attempts logged)">
                @php $tz = config('app.timezone', 'Asia/Colombo'); @endphp

                @if ($complaint->serviceVisits->isNotEmpty())
                    <div class="space-y-2 mb-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Confirmed / Scheduled Visits</p>
                        @foreach ($complaint->serviceVisits as $visit)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-brand-200 bg-brand-50/40 px-3.5 py-2.5 text-xs">
                                <div>
                                    <span class="font-mono font-bold text-brand-700">{{ $visit->visit_number }}</span>
                                    <span class="ml-2 font-medium text-navy-900">{{ $visit->technician?->user?->name }}</span>
                                    <p class="text-slate-600 mt-0.5">
                                        {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                                        {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }} ({{ $tz }})
                                    </p>
                                </div>
                                <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($complaint->appointmentProposals->isNotEmpty())
                    <div class="space-y-2.5">
                        @foreach ($complaint->appointmentProposals as $proposal)
                            <div class="rounded-lg border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-navy-900">
                                            {{ $proposal->is_admin_intervention ? 'Admin Resolution (#'.$proposal->attempt_number.')' : 'Attempt #'.$proposal->attempt_number }}
                                        </span>
                                        <x-ui.badge :variant="$proposal->status->badgeVariant()" size="sm">{{ $proposal->status->label() }}</x-ui.badge>
                                    </div>
                                    <span class="text-slate-500">
                                        {{ $proposal->proposed_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                                        {{ $proposal->proposed_end_at?->timezone($tz)->format('h:i A') }}
                                    </span>
                                </div>
                                <p class="text-slate-700 mt-1"><span class="font-semibold">Technician:</span> {{ $proposal->technician?->user?->name }} &middot; <span class="font-semibold">Work Plan:</span> {{ $proposal->work_plan }}</p>
                                @if ($proposal->rejection_reason)
                                    <p class="text-rose-700 mt-1"><span class="font-semibold">Reschedule Reason:</span> {{ $proposal->rejection_reason }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500 italic">No appointment proposals submitted yet.</p>
                @endif
            </x-ui.card>

            {{-- Attachments Card --}}
            <x-ui.card title="Attachments ({{ $complaint->attachments->count() }})">
                @if ($complaint->attachments->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5">
                        @foreach ($complaint->attachments as $attachment)
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5 bg-slate-50/70">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-navy-900 truncate">{{ $attachment->original_name }}</p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ strtoupper($attachment->attachment_type) }} &middot; {{ $attachment->humanSize() }} &middot; By {{ $attachment->uploadedBy?->name }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <x-ui.button :href="route('admin.complaints.attachments.download', [$complaint, $attachment])" target="_blank" size="xs" variant="outline" icon="eye">
                                        View
                                    </x-ui.button>
                                    <x-ui.button :href="route('admin.complaints.attachments.download', [$complaint, $attachment])" download="{{ $attachment->original_name }}" size="xs" variant="outline" icon="download">
                                        Download
                                    </x-ui.button>
                                    <form method="POST" action="{{ route('admin.complaints.attachments.destroy', [$complaint, $attachment]) }}" onsubmit="return confirm('Delete this attachment?');">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Delete</x-ui.button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500 italic mb-4">No files attached to this complaint yet.</p>
                @endif

                <form method="POST" action="{{ route('admin.complaints.attachments.store', $complaint) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 pt-3 border-t border-slate-100">
                    @csrf
                    <div class="flex-1 min-w-60">
                        <label class="block text-xs font-medium text-navy-900 mb-1">Upload Evidence / Document (Images, PDF, MP4/MOV)</label>
                        <input type="file" name="attachments[]" multiple required class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                    </div>
                    <x-ui.button type="submit" size="sm" variant="primary" icon="upload">Upload</x-ui.button>
                </form>
            </x-ui.card>

            {{-- Comments Thread --}}
            <x-ui.card title="Comments & Updates">
                <div class="space-y-3 mb-5">
                    @forelse ($complaint->comments as $comment)
                        <div @class([
                            'rounded-lg border px-4 py-3 text-sm',
                            'bg-amber-50/70 border-amber-200' => $comment->is_internal,
                            'bg-white border-slate-200' => ! $comment->is_internal,
                        ])>
                            <div class="flex items-center justify-between gap-2 text-xs mb-1">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-navy-900">{{ $comment->author?->name }}</span>
                                    @if ($comment->is_internal)
                                        <x-ui.badge variant="amber" size="sm">Internal Note</x-ui.badge>
                                    @endif
                                </div>
                                <span class="text-slate-400">{{ $comment->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</span>
                            </div>
                            <p class="text-slate-700 whitespace-pre-line">{{ $comment->body }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No comments recorded yet.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('admin.complaints.comments.store', $complaint) }}" class="space-y-3 pt-3 border-t border-slate-100">
                    @csrf
                    <x-ui.textarea label="Add Comment / Staff Note" name="body" rows="3" placeholder="Enter update for customer or internal dispatch note..." required />
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" name="is_internal" value="1" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                            <span>Internal staff/technician note (hidden from customer)</span>
                        </label>
                        <x-ui.button type="submit" size="sm" variant="primary" icon="send">Post Comment</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            {{-- Immutable Status Timeline --}}
            <x-ui.card title="Status History Timeline">
                <div class="space-y-3">
                    @forelse ($complaint->statusHistories as $entry)
                        @php $toEnum = $entry->toStatusEnum(); @endphp
                        <div class="flex items-start justify-between gap-4 border-l-2 border-brand-500 pl-3.5 py-1">
                            <div>
                                <div class="flex items-center gap-2">
                                    <x-ui.badge :variant="$toEnum?->badgeVariant() ?? 'neutral'" size="sm">
                                        {{ $toEnum?->label() ?? $entry->to_status }}
                                    </x-ui.badge>
                                    @if ($entry->changedBy)
                                        <span class="text-xs text-slate-600">by {{ $entry->changedBy->name }}</span>
                                    @endif
                                </div>
                                @if ($entry->reason)
                                    <p class="text-xs text-slate-600 mt-1">{{ $entry->reason }}</p>
                                @endif
                            </div>
                            <span class="text-[11px] text-slate-400 shrink-0">
                                {{ $entry->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                            </span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No status history entries yet.</p>
                    @endforelse
                </div>
            </x-ui.card>
        </div>

        {{-- Sidebar Operational Actions --}}
        <div class="space-y-6">
            {{-- Technician Assignment Card --}}
            <x-ui.card title="Technician Assignment">
                @if ($complaint->activeAssignment?->technician)
                    @php $activeTech = $complaint->activeAssignment->technician; @endphp
                    <div class="rounded-lg bg-brand-50/60 border border-brand-200 p-3.5 mb-4 text-xs">
                        <p class="text-brand-700 font-semibold uppercase tracking-wider">Currently Assigned</p>
                        <p class="text-sm font-bold text-navy-900 mt-1">{{ $activeTech->user?->name }}</p>
                        <p class="text-slate-600">{{ $activeTech->employee_code }} &middot; {{ $activeTech->position?->name }}</p>
                        <p class="text-slate-600">Phone: {{ $activeTech->user?->phone }}</p>
                        <p class="text-slate-500 mt-1">Assigned: {{ $complaint->activeAssignment->assigned_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</p>
                    </div>
                @endif

                @if ($suggestedTechnicians->isNotEmpty())
                    <div class="mb-4">
                        <p class="text-xs font-semibold text-slate-600 mb-1.5">Suggested for {{ $complaint->worksite?->district?->name }}</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($suggestedTechnicians->take(4) as $sug)
                                <span class="inline-flex items-center px-2 py-1 rounded bg-emerald-50 text-emerald-800 text-[11px] font-medium border border-emerald-200">
                                    {{ $sug['technician']->user?->name }} ({{ $sug['technician']->employee_code }})
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.complaints.assign', $complaint) }}" class="space-y-3">
                    @csrf
                    <x-ui.select
                        label="{{ $complaint->activeAssignment ? 'Reassign Technician' : 'Assign Technician' }}"
                        name="technician_id"
                        :options="$approvedTechnicians->mapWithKeys(fn ($t) => [$t->id => ($t->user?->name.' ('.$t->employee_code.' — '.($t->position?->name ?? 'Technician').')')])->all()"
                        :selected="$complaint->activeAssignment?->technician_id"
                        placeholder="Select approved technician..."
                        required
                    />
                    <x-ui.input label="Assignment Notes" name="notes" placeholder="Dispatch instructions..." />
                    @if ($complaint->activeAssignment)
                        <x-ui.input label="Reassignment Reason" name="reassignment_reason" placeholder="Why reassigning?" />
                    @endif
                    <x-ui.button type="submit" variant="primary" icon="user-check" class="w-full justify-center">
                        {{ $complaint->activeAssignment ? 'Reassign Technician' : 'Assign Technician' }}
                    </x-ui.button>
                </form>

                @if (! $complaint->activeAssignment)
                    <form method="POST" action="{{ route('admin.complaints.open-acceptance', $complaint) }}" class="mt-4 pt-4 border-t border-slate-100">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_open_for_acceptance" value="{{ $complaint->is_open_for_acceptance ? '0' : '1' }}">
                        <x-ui.button type="submit" variant="outline" size="sm" class="w-full justify-center">
                            {{ $complaint->is_open_for_acceptance ? 'Close Technician Self-Acceptance' : 'Open for Technician Self-Acceptance' }}
                        </x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            {{-- Priority Card --}}
            <x-ui.card title="Schedule / Resolve Appointment">
                @php $tz = config('app.timezone', 'Asia/Colombo'); @endphp
                <form method="POST" action="{{ route('admin.appointments.schedule', $complaint) }}" class="space-y-3">
                    @csrf
                    <x-ui.select
                        label="Technician"
                        name="technician_id"
                        :options="$approvedTechnicians->mapWithKeys(fn ($t) => [$t->id => ($t->user?->name.' ('.$t->employee_code.')')])->all()"
                        :selected="$complaint->activeAssignment?->technician_id"
                        placeholder="Select technician..."
                        required
                    />
                    <x-ui.input label="Date (Asia/Colombo)" name="appointment_date" type="date" :value="now($tz)->addDay()->toDateString()" required />
                    <div class="grid grid-cols-2 gap-2">
                        <x-ui.input label="Start Time" name="start_time" type="time" value="09:00" required />
                        <x-ui.input label="End Time" name="end_time" type="time" value="11:00" required />
                    </div>
                    <x-ui.textarea label="Work Plan" name="work_plan" rows="2" placeholder="Field service schedule plan..." required />
                    <x-ui.input label="Notes (Optional)" name="additional_notes" placeholder="Site access instructions..." />
                    <x-ui.button type="submit" variant="primary" size="sm" icon="calendar-check" class="w-full justify-center">
                        Confirm Appointment
                    </x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Change Priority">
                <form method="POST" action="{{ route('admin.complaints.priority', $complaint) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <x-ui.select
                        label="Priority Level"
                        name="priority_id"
                        :options="$priorities->pluck('name', 'id')->all()"
                        :selected="$complaint->priority_id"
                        required
                    />
                    <x-ui.button type="submit" variant="outline" size="sm" class="w-full justify-center">Update Priority</x-ui.button>
                </form>
            </x-ui.card>

            {{-- Status Transition Card --}}
            @php $allowedNext = $complaint->current_status->allowedTransitions(); @endphp
            @if ($allowedNext !== [])
                <x-ui.card title="Update Status">
                    <form method="POST" action="{{ route('admin.complaints.status', $complaint) }}" class="space-y-3">
                        @csrf
                        @method('PATCH')
                        <x-ui.select
                            label="Next Status"
                            name="status"
                            :options="collect($allowedNext)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                            placeholder="Choose next status..."
                            required
                        />
                        <x-ui.input label="Reason / Note" name="reason" placeholder="Optional transition explanation..." />
                        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full justify-center">Apply Status</x-ui.button>
                    </form>
                </x-ui.card>
            @endif

            {{-- Cancel / Reopen Actions --}}
            @can('cancel', $complaint)
                <x-ui.card title="Cancel Complaint">
                    <form method="POST" action="{{ route('admin.complaints.cancel', $complaint) }}" class="space-y-3">
                        @csrf
                        <x-ui.textarea label="Cancellation Reason" name="reason" rows="2" placeholder="Explain cancellation reason..." required />
                        <x-ui.button type="submit" variant="danger" size="sm" class="w-full justify-center">Cancel Complaint</x-ui.button>
                    </form>
                </x-ui.card>
            @endcan

            @can('reopen', $complaint)
                <x-ui.card title="Reopen Complaint">
                    <form method="POST" action="{{ route('admin.complaints.reopen', $complaint) }}" class="space-y-3">
                        @csrf
                        <x-ui.textarea label="Reopen Reason" name="reason" rows="2" placeholder="Why is this ticket being reopened?" required />
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" name="is_open_for_acceptance" value="1" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                            <span>Open immediately for technician acceptance</span>
                        </label>
                        <x-ui.button type="submit" variant="primary" size="sm" class="w-full justify-center">Reopen Complaint</x-ui.button>
                    </form>
                </x-ui.card>
            @endcan
        </div>
    </div>
</x-layouts.app>
