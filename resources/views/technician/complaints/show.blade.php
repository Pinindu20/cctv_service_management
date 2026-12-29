<x-layouts.app :title="$complaint->complaint_number.' — '.$complaint->title" subtitle="Field inspection sheet, site location, attachments, and job status controls">
    <x-slot:headerActions>
        <x-ui.button :href="route('technician.complaints.index')" variant="outline" size="sm" icon="arrow-left">
            Back to Queue
        </x-ui.button>
    </x-slot:headerActions>

    <div data-ajax-links class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- Job Summary --}}
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <span class="font-mono text-sm font-bold text-brand-700 bg-brand-50 px-2.5 py-1 rounded-lg">
                            {{ $complaint->complaint_number }}
                        </span>
                        <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>
                            {{ $complaint->current_status->label() }}
                        </x-ui.badge>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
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

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100 text-xs">
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Customer &amp; Site Contact</p>
                            <p class="text-sm font-semibold text-navy-900 mt-0.5">{{ $complaint->customer?->user?->name }}</p>
                            <p class="text-slate-600">Site Phone: {{ $complaint->worksite?->contact_number ?: $complaint->customer?->user?->phone }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Worksite Location</p>
                            <p class="text-sm font-semibold text-navy-900 mt-0.5">{{ $complaint->worksite?->site_name }}</p>
                            <p class="text-slate-600">{{ $complaint->worksite?->address_line_1 }}</p>
                            <p class="text-slate-500">{{ $complaint->worksite?->district?->name }} / {{ $complaint->worksite?->town?->name }}</p>
                            @if ($complaint->worksite?->google_maps_link)
                                <a href="{{ $complaint->worksite->google_maps_link }}" target="_blank" rel="noopener" class="inline-block mt-1 text-brand-700 font-medium hover:underline">
                                    Open Worksite on Maps &rarr;
                                </a>
                            @endif
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Category &amp; Service</p>
                            <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $complaint->category?->name }} &rarr; {{ $complaint->serviceType?->name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Equipment</p>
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
            @php
                $tz = config('app.timezone', 'Asia/Colombo');
                $techProposalsUsed = $complaint->appointmentProposals->where('is_admin_intervention', false)->count();
                $maxProposals = (int) config('service_management.scheduling.max_appointment_proposals', 3);
                $hasPendingProposal = $complaint->appointmentProposals->contains(fn ($p) => $p->isPending());
            @endphp

            @if ($complaint->appointmentProposals->isNotEmpty() || $complaint->serviceVisits->isNotEmpty())
                <x-ui.card title="Appointment Proposals ({{ $techProposalsUsed }} / {{ $maxProposals }} Attempts Used)">
                    @if ($complaint->serviceVisits->isNotEmpty())
                        <div class="space-y-2 mb-4">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Confirmed Visits</p>
                            @foreach ($complaint->serviceVisits as $visit)
                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-brand-200 bg-brand-50/40 px-3.5 py-2.5 text-xs">
                                    <div>
                                        <span class="font-mono font-bold text-brand-700">{{ $visit->visit_number }}</span>
                                        <p class="text-slate-700 mt-0.5">
                                            {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                                            {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                                        <x-ui.button :href="route('technician.visits.show', $visit)" size="xs" variant="primary" icon="wrench">
                                            {{ $visit->report ? 'Report' : 'Execute Job' }}
                                        </x-ui.button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if ($complaint->appointmentProposals->isNotEmpty())
                        <div class="space-y-2">
                            @foreach ($complaint->appointmentProposals as $proposal)
                                <div class="rounded-lg border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="font-semibold text-navy-900">
                                                {{ $proposal->is_admin_intervention ? 'Admin Scheduled (#'.$proposal->attempt_number.')' : 'Attempt #'.$proposal->attempt_number }}
                                            </span>
                                            <x-ui.badge :variant="$proposal->status->badgeVariant()" size="sm">{{ $proposal->status->label() }}</x-ui.badge>
                                        </div>
                                        <span class="text-slate-500">
                                            {{ $proposal->proposed_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                                            {{ $proposal->proposed_end_at?->timezone($tz)->format('h:i A') }}
                                        </span>
                                    </div>
                                    <p class="text-slate-600 mt-1">{{ $proposal->work_plan }}</p>
                                    @if ($proposal->rejection_reason)
                                        <p class="text-rose-700 mt-1"><span class="font-semibold">Customer Reschedule Reason:</span> {{ $proposal->rejection_reason }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            @endif

            {{-- Attachments --}}
            <x-ui.card title="Attachments ({{ $complaint->attachments->count() }})">
                @if ($complaint->attachments->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5">
                        @foreach ($complaint->attachments as $attachment)
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3.5 py-2.5 bg-slate-50/70">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-navy-900 truncate">{{ $attachment->original_name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ strtoupper($attachment->attachment_type) }} &middot; {{ $attachment->humanSize() }}</p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <x-ui.button :href="route('technician.complaints.attachments.download', [$complaint, $attachment])" target="_blank" size="xs" variant="outline" icon="eye">
                                        View
                                    </x-ui.button>
                                    <x-ui.button :href="route('technician.complaints.attachments.download', [$complaint, $attachment])" download="{{ $attachment->original_name }}" size="xs" variant="outline" icon="download">
                                        Download
                                    </x-ui.button>
                                    @can('delete', $attachment)
                                        <form method="POST" action="{{ route('technician.complaints.attachments.destroy', [$complaint, $attachment]) }}" onsubmit="return confirm('Delete this attachment?');">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Delete</x-ui.button>
                                        </form>
                                    @endcan
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500 italic mb-4">No attachments uploaded yet.</p>
                @endif

                @can('uploadAttachment', $complaint)
                    <form method="POST" action="{{ route('technician.complaints.attachments.store', $complaint) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 pt-3 border-t border-slate-100">
                        @csrf
                        <div class="flex-1 min-w-60">
                            <label class="block text-xs font-medium text-navy-900 mb-1">Upload Field Photos / Diagnostic Report</label>
                            <input type="file" name="attachments[]" multiple required class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                        </div>
                        <x-ui.button type="submit" size="sm" variant="primary" icon="upload">Upload</x-ui.button>
                    </form>
                @endcan
            </x-ui.card>

            {{-- Comments --}}
            <x-ui.card title="Comments & Field Notes">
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

                @can('comment', $complaint)
                    <form method="POST" action="{{ route('technician.complaints.comments.store', $complaint) }}" class="space-y-3 pt-3 border-t border-slate-100">
                        @csrf
                        <x-ui.textarea label="Post Update / Note" name="body" rows="3" placeholder="Share diagnostic findings or ETA with customer / dispatch..." required />
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" name="is_internal" value="1" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                <span>Internal technician/admin note only</span>
                            </label>
                            <x-ui.button type="submit" size="sm" variant="primary" icon="send">Post Comment</x-ui.button>
                        </div>
                    </form>
                @endcan
            </x-ui.card>

            {{-- Status Timeline --}}
            <x-ui.card title="Status History">
                <div class="space-y-3">
                    @foreach ($complaint->statusHistories as $entry)
                        @php $toEnum = $entry->toStatusEnum(); @endphp
                        <div class="flex items-start justify-between gap-4 border-l-2 border-brand-500 pl-3.5 py-1">
                            <div>
                                <x-ui.badge :variant="$toEnum?->badgeVariant() ?? 'neutral'" size="sm">
                                    {{ $toEnum?->label() ?? $entry->to_status }}
                                </x-ui.badge>
                                @if ($entry->reason)
                                    <p class="text-xs text-slate-600 mt-1">{{ $entry->reason }}</p>
                                @endif
                            </div>
                            <span class="text-[11px] text-slate-400 shrink-0">{{ $entry->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</span>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        </div>

        {{-- Right Sidebar: Accept or Update Status --}}
        <div class="space-y-6">
            @can('accept', $complaint)
                <x-ui.card title="Claim This Complaint">
                    <p class="text-xs text-slate-600 mb-3">
                        This ticket is open for self-acceptance. Claiming assigns it exclusively to you under transactional lock.
                    </p>
                    <form method="POST" action="{{ route('technician.complaints.accept', $complaint) }}" class="space-y-3">
                        @csrf
                        <x-ui.input label="Acceptance Note (Optional)" name="notes" placeholder="Initial arrival plan..." />
                        <x-ui.button type="submit" variant="primary" icon="check-circle-2" class="w-full justify-center">
                            Accept This Complaint
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endcan

            @if ($complaint->isAssignedToTechnician($technician->id))
                @if (
                    in_array($complaint->current_status, [\App\Enums\ComplaintStatus::Assigned, \App\Enums\ComplaintStatus::AppointmentProposed], true)
                    && ! $hasPendingProposal
                    && $techProposalsUsed < $maxProposals
                )
                    <x-ui.card title="Propose Appointment (Attempt {{ $techProposalsUsed + 1 }} / {{ $maxProposals }})">
                        <form method="POST" action="{{ route('technician.complaints.proposals.store', $complaint) }}" class="space-y-3">
                            @csrf
                            <x-ui.input label="Appointment Date (Asia/Colombo)" name="appointment_date" type="date" :value="old('appointment_date', now($tz)->addDay()->toDateString())" required />
                            <div class="grid grid-cols-2 gap-2">
                                <x-ui.input label="Start Time" name="start_time" type="time" :value="old('start_time', '09:00')" required />
                                <x-ui.input label="End Time" name="end_time" type="time" :value="old('end_time', '11:00')" required />
                            </div>
                            <x-ui.input label="Estimated Duration (mins)" name="estimated_duration_minutes" type="number" min="15" max="720" :value="old('estimated_duration_minutes', 120)" />
                            <x-ui.textarea label="Work Plan" name="work_plan" rows="2" placeholder="Inspection, cable testing, NVR diagnostics..." required>{{ old('work_plan') }}</x-ui.textarea>
                            <x-ui.input label="Additional Notes (Optional)" name="additional_notes" :value="old('additional_notes')" placeholder="Parking/ladder/site contact notes..." />
                            <x-ui.button type="submit" variant="primary" size="sm" icon="calendar-plus" class="w-full justify-center">
                                Send Proposal (Attempt {{ $techProposalsUsed + 1 }})
                            </x-ui.button>
                        </form>
                    </x-ui.card>
                @elseif ($techProposalsUsed >= $maxProposals && $complaint->current_status === \App\Enums\ComplaintStatus::AdminReviewRequired)
                    <x-ui.alert variant="warning" title="Admin Review Required">
                        All 3 appointment proposal attempts were declined. Admin dispatch will resolve scheduling.
                    </x-ui.alert>
                @endif

                <x-ui.card title="Field Work Status">
                    @php
                        $techAllowed = collect($complaint->current_status->allowedTransitions())
                            ->filter(fn ($s) => in_array($s, [
                                \App\Enums\ComplaintStatus::Scheduled,
                                \App\Enums\ComplaintStatus::InProgress,
                                \App\Enums\ComplaintStatus::CompletedAwaitingConfirmation,
                                \App\Enums\ComplaintStatus::AdminReviewRequired,
                            ], true));
                    @endphp
                    @if ($techAllowed->isNotEmpty())
                        <form method="POST" action="{{ route('technician.complaints.status', $complaint) }}" class="space-y-3">
                            @csrf
                            @method('PATCH')
                            <x-ui.select
                                label="Transition To"
                                name="status"
                                :options="$techAllowed->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                                placeholder="Choose next field stage..."
                                required
                            />
                            <x-ui.input label="Work Note / Reason" name="reason" placeholder="Summary of action taken..." />
                            <x-ui.button type="submit" variant="primary" size="sm" class="w-full justify-center">
                                Update Job Status
                            </x-ui.button>
                        </form>
                    @else
                        <p class="text-xs text-slate-500">No further field transitions available from {{ $complaint->current_status->label() }}.</p>
                    @endif
                </x-ui.card>
            @endif
        </div>
    </div>
</x-layouts.app>
