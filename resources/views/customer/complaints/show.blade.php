<x-layouts.app :title="$complaint->complaint_number.' — '.$complaint->title" subtitle="Track status updates, assigned technician details, attachments, and comments">
    <x-slot:headerActions>
        <x-ui.button :href="route('customer.complaints.index')" variant="outline" size="sm" icon="arrow-left">
            All Complaints
        </x-ui.button>
    </x-slot:headerActions>

    <div data-ajax-links class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- Ticket Summary --}}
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
                        Submitted: {{ $complaint->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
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

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-3 border-t border-slate-100 text-xs">
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Worksite</p>
                            <p class="text-sm font-semibold text-navy-900 mt-0.5">{{ $complaint->worksite?->site_name }}</p>
                            <p class="text-slate-500">{{ $complaint->worksite?->district?->name }} / {{ $complaint->worksite?->town?->name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Category &amp; Service</p>
                            <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $complaint->category?->name }}</p>
                            <p class="text-slate-500">{{ $complaint->serviceType?->name }}</p>
                        </div>
                        <div>
                            <p class="text-slate-400 uppercase font-semibold tracking-wider">Equipment</p>
                            @if ($complaint->asset)
                                <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $complaint->asset->asset_tag }}</p>
                                <p class="text-slate-500">{{ $complaint->asset->asset_type }} {{ $complaint->asset->model }}</p>
                            @else
                                <p class="text-slate-400 italic mt-0.5">General site issue</p>
                            @endif
                        </div>
                    </div>
                </div>
            </x-ui.card>

            {{-- Appointment Proposals & Confirmed Visits --}}
            @php
                $tz = config('app.timezone', 'Asia/Colombo');
                $pendingProposal = $complaint->appointmentProposals->first(fn ($p) => $p->isPending());
            @endphp

            @if ($pendingProposal)
                <x-ui.card title="Appointment Proposal Awaiting Your Approval (Attempt {{ $pendingProposal->attempt_number }} / 3)">
                    <div class="rounded-xl border border-amber-200 bg-amber-50/50 p-4 space-y-4">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-navy-900">
                                    {{ $pendingProposal->proposed_start_at?->timezone($tz)->format('l, d M Y · h:i A') }} &ndash;
                                    {{ $pendingProposal->proposed_end_at?->timezone($tz)->format('h:i A') }} ({{ $tz }})
                                </p>
                                <p class="text-xs text-slate-600 mt-1">
                                    Estimated Duration: {{ $pendingProposal->estimated_duration_minutes }} minutes &middot;
                                    Technician: {{ $pendingProposal->technician?->user?->name }}
                                </p>
                                <p class="text-xs text-slate-700 mt-2"><span class="font-semibold">Work Plan:</span> {{ $pendingProposal->work_plan }}</p>
                                @if ($pendingProposal->additional_notes)
                                    <p class="text-xs text-slate-600 mt-1"><span class="font-semibold">Notes:</span> {{ $pendingProposal->additional_notes }}</p>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('customer.proposals.accept', $pendingProposal) }}">
                                @csrf
                                <x-ui.button type="submit" variant="primary" size="sm" icon="check-circle-2">Accept Appointment</x-ui.button>
                            </form>
                        </div>

                        <form method="POST" action="{{ route('customer.proposals.reject', $pendingProposal) }}" class="flex flex-wrap items-end gap-3 pt-3 border-t border-amber-200">
                            @csrf
                            <div class="flex-1 min-w-60">
                                <x-ui.input label="Cannot make this time? Provide rescheduling reason" name="reason" placeholder="Share preferred time or unavailability reason..." required />
                            </div>
                            <x-ui.button type="submit" variant="danger" size="md" icon="calendar-x">Request Rescheduling</x-ui.button>
                        </form>
                    </div>
                </x-ui.card>
            @endif

            @if ($complaint->appointmentProposals->isNotEmpty() || $complaint->serviceVisits->isNotEmpty())
                <x-ui.card title="Appointment Schedule & Proposal History">
                    @if ($complaint->serviceVisits->isNotEmpty())
                        <div class="space-y-2 mb-4">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Confirmed Service Visits</p>
                            @foreach ($complaint->serviceVisits as $visit)
                                <div class="rounded-lg border border-brand-200 bg-brand-50/40 px-3.5 py-3 text-xs space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono font-bold text-brand-700">{{ $visit->visit_number }}</span>
                                            <p class="text-slate-700 mt-0.5">
                                                {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash;
                                                {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                                            </p>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                                            @if ($visit->report)
                                                <x-ui.button :href="route('customer.complaints.reports.pdf', [$complaint, $visit->report])" size="xs" variant="primary" icon="file-down">
                                                    Download PDF ({{ $visit->report->report_number }})
                                                </x-ui.button>
                                                @if ($visit->report->hasQuotation())
                                                    @php $qtnNum = $visit->report->resolvedQuotationNumber(); @endphp
                                                    <x-ui.button
                                                        type="button"
                                                        size="xs"
                                                        variant="outline"
                                                        icon="file-spreadsheet"
                                                        x-on:click="$dispatch('open-billing-pdf', { type: 'quotation', label: 'Quotation', number: '{{ $qtnNum }}', preview_url: '{{ route('customer.complaints.reports.billing-document.preview', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'quotation']) }}', download_url: '{{ route('customer.complaints.reports.billing-document.download', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'quotation']) }}' })"
                                                    >
                                                        Quotation ({{ $qtnNum }})
                                                    </x-ui.button>
                                                    <x-ui.button :href="route('customer.complaints.reports.billing-document.download', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'quotation'])" size="xs" variant="outline" icon="download">
                                                        Download Quotation
                                                    </x-ui.button>
                                                @endif
                                                @if ($visit->report->hasInvoice())
                                                    @php $invNum = $visit->report->resolvedInvoiceNumber(); @endphp
                                                    <x-ui.button
                                                        type="button"
                                                        size="xs"
                                                        variant="outline"
                                                        icon="receipt"
                                                        x-on:click="$dispatch('open-billing-pdf', { type: 'invoice', label: 'Invoice', number: '{{ $invNum }}', preview_url: '{{ route('customer.complaints.reports.billing-document.preview', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'invoice']) }}', download_url: '{{ route('customer.complaints.reports.billing-document.download', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'invoice']) }}' })"
                                                    >
                                                        Invoice ({{ $invNum }})
                                                    </x-ui.button>
                                                    <x-ui.button :href="route('customer.complaints.reports.billing-document.download', ['complaint' => $complaint, 'report' => $visit->report, 'type' => 'invoice'])" size="xs" variant="outline" icon="download">
                                                        Download Invoice
                                                    </x-ui.button>
                                                @endif
                                            @endif
                                        </div>
                                    </div>

                                    @if ($visit->report)
                                        @php $rep = $visit->report; @endphp
                                        <div class="pt-2 border-t border-brand-200/70 space-y-1 text-slate-700">
                                            <p><span class="font-semibold text-navy-900">Work Performed:</span> {{ $rep->work_performed }}</p>
                                            @if ($rep->problems_identified)
                                                <p><span class="font-semibold text-navy-900">Problems Identified:</span> {{ $rep->problems_identified }}</p>
                                            @endif
                                            @if ($rep->replaced_equipment)
                                                <p><span class="font-semibold text-navy-900">Replaced Equipment:</span> {{ $rep->replaced_equipment }}</p>
                                            @endif
                                            @if ($rep->materials->isNotEmpty())
                                                <p>
                                                    <span class="font-semibold text-navy-900">Used Materials:</span>
                                                    {{ $rep->materials->map(fn ($m) => $m->material_name.' ('.$m->quantity.' '.$m->unit.')')->implode(', ') }}
                                                </p>
                                            @endif
                                            @if ($rep->expenses->isNotEmpty())
                                                <p>
                                                    <span class="font-semibold text-navy-900">Other Expenses:</span>
                                                    {{ $rep->expenses->map(fn ($e) => $e->expense_name.' ('.number_format((float) $e->price, 2).')')->implode(', ') }}
                                                </p>
                                            @endif
                                            @if ($rep->attachments->isNotEmpty())
                                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                                    @foreach ($rep->attachments as $photo)
                                                        <a href="{{ route('customer.complaints.reports.photos.view', [$complaint, $rep, $photo]) }}" target="_blank" class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-medium text-brand-700 hover:bg-brand-50">
                                                            {{ ucfirst($photo->photo_category) }}: {{ $photo->original_name }}
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endif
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
                                        <span class="text-slate-500">{{ $proposal->proposed_start_at?->timezone($tz)->format('d M Y, h:i A') }}</span>
                                    </div>
                                    <p class="text-slate-600 mt-1">{{ $proposal->work_plan }}</p>
                                    @if ($proposal->rejection_reason)
                                        <p class="text-rose-700 mt-1"><span class="font-semibold">Reschedule Reason:</span> {{ $proposal->rejection_reason }}</p>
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
                                    <x-ui.button :href="route('customer.complaints.attachments.download', [$complaint, $attachment])" target="_blank" size="xs" variant="outline" icon="eye">
                                        View
                                    </x-ui.button>
                                    <x-ui.button :href="route('customer.complaints.attachments.download', [$complaint, $attachment])" download="{{ $attachment->original_name }}" size="xs" variant="outline" icon="download">
                                        Download
                                    </x-ui.button>
                                    @can('delete', $attachment)
                                        <form method="POST" action="{{ route('customer.complaints.attachments.destroy', [$complaint, $attachment]) }}" onsubmit="return confirm('Delete this attachment?');">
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
                    <p class="text-xs text-slate-500 italic mb-4">No files attached.</p>
                @endif

                @can('uploadAttachment', $complaint)
                    <form method="POST" action="{{ route('customer.complaints.attachments.store', $complaint) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 pt-3 border-t border-slate-100">
                        @csrf
                        <div class="flex-1 min-w-60">
                            <label class="block text-xs font-medium text-navy-900 mb-1">Add Supporting Media / PDF</label>
                            <input type="file" name="attachments[]" multiple required class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                        </div>
                        <x-ui.button type="submit" size="sm" variant="primary" icon="upload">Upload</x-ui.button>
                    </form>
                @endcan
            </x-ui.card>

            {{-- Comments --}}
            <x-ui.card title="Comments">
                <div class="space-y-3 mb-5">
                    @forelse ($complaint->comments as $comment)
                        <div class="rounded-lg border border-slate-200 px-4 py-3 text-sm bg-white">
                            <div class="flex items-center justify-between gap-2 text-xs mb-1">
                                <span class="font-semibold text-navy-900">{{ $comment->author?->name }}</span>
                                <span class="text-slate-400">{{ $comment->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</span>
                            </div>
                            <p class="text-slate-700 whitespace-pre-line">{{ $comment->body }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No comments yet.</p>
                    @endforelse
                </div>

                @can('comment', $complaint)
                    <form method="POST" action="{{ route('customer.complaints.comments.store', $complaint) }}" class="space-y-3 pt-3 border-t border-slate-100">
                        @csrf
                        <x-ui.textarea label="Add Comment" name="body" rows="3" placeholder="Share access notes or respond to technician updates..." required />
                        <div class="flex justify-end">
                            <x-ui.button type="submit" size="sm" variant="primary" icon="send">Post Comment</x-ui.button>
                        </div>
                    </form>
                @endcan
            </x-ui.card>

            {{-- Status History --}}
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

        {{-- Right Sidebar: Assigned Technician + Actions --}}
        <div class="space-y-6">
            <x-ui.card title="Assigned Technician">
                @if ($complaint->activeAssignment?->technician)
                    @php $tech = $complaint->activeAssignment->technician; @endphp
                    <div class="space-y-2 text-sm">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 font-bold flex items-center justify-center">
                                {{ strtoupper(substr($tech->user?->name ?? 'T', 0, 1)) }}
                            </div>
                            <div>
                                <p class="font-bold text-navy-900">{{ $tech->user?->name }}</p>
                                <p class="text-xs text-slate-500">{{ $tech->position?->name ?? 'Field Technician' }} &middot; {{ $tech->employee_code }}</p>
                            </div>
                        </div>
                        <div class="pt-2 border-t border-slate-100 text-xs space-y-1 text-slate-600">
                            <p><span class="font-semibold text-navy-900">Contact Phone:</span> {{ $tech->user?->phone }}</p>
                            <p><span class="font-semibold text-navy-900">Assigned At:</span> {{ $complaint->activeAssignment->assigned_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</p>
                        </div>
                    </div>
                @else
                    <p class="text-xs text-slate-500">
                        Your complaint is awaiting technician assignment. Technician contact details will appear here once assigned.
                    </p>
                @endif
            </x-ui.card>

            @if ($complaint->serviceVisits->contains(fn ($v) => in_array($v->status, [\App\Enums\ServiceVisitStatus::Scheduled, \App\Enums\ServiceVisitStatus::EnRoute, \App\Enums\ServiceVisitStatus::Arrived, \App\Enums\ServiceVisitStatus::InProgress], true)))
                <div id="customer-live-tracking-card" data-ajax-preserve>
                    <x-ui.card title="Live Technician Tracking">
                        <p id="customer-tracking-status-text" class="text-xs font-semibold text-navy-900">Checking tracking availability...</p>
                        <p id="customer-tracking-coords-text" class="text-[11px] text-slate-500 mt-1 mb-3">Coordinates appear only when technician is On The Way or your visit is approaching.</p>
                        <div
                            id="customer-live-tracking-map"
                            data-complaint-id="{{ $complaint->id }}"
                            data-poll-url="{{ route('customer.complaints.tracking', $complaint) }}"
                            data-poll-seconds="{{ config('service_management.tracking.update_interval_seconds', 15) }}"
                            class="w-full h-56 rounded-xl border border-slate-200 bg-slate-50 z-0"
                        ></div>
                    </x-ui.card>
                </div>
            @endif

            @if ($complaint->current_status === \App\Enums\ComplaintStatus::CompletedAwaitingConfirmation)
                <x-ui.card title="Confirm Resolution or Request Inspection">
                    <p class="text-xs text-slate-600 mb-3">Our technician submitted the service report. Confirm completion or request further inspection if anything remains unresolved.</p>
                    <form method="POST" action="{{ route('customer.complaints.confirm-completion', $complaint) }}">
                        @csrf
                        <x-ui.button type="submit" variant="primary" size="sm" icon="check-circle-2" class="w-full justify-center">
                            Confirm Completion
                        </x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('customer.complaints.request-inspection', $complaint) }}" class="space-y-2.5 mt-4 pt-4 border-t border-slate-100">
                        @csrf
                        <x-ui.textarea label="Need Further Inspection?" name="reason" rows="2" placeholder="Describe what still needs attention..." required />
                        <x-ui.button type="submit" variant="danger" size="sm" icon="alert-circle" class="w-full justify-center">
                            Request Further Inspection
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endif

            @can('cancel', $complaint)
                <x-ui.card title="Cancel Request">
                    <form method="POST" action="{{ route('customer.complaints.cancel', $complaint) }}" class="space-y-3">
                        @csrf
                        <x-ui.textarea label="Reason for Cancellation" name="reason" rows="2" placeholder="Why do you wish to cancel?" required />
                        <x-ui.button type="submit" variant="danger" size="sm" class="w-full justify-center">Cancel Complaint</x-ui.button>
                    </form>
                </x-ui.card>
            @endcan

            @can('reopen', $complaint)
                <x-ui.card title="Reopen Complaint">
                    <form method="POST" action="{{ route('customer.complaints.reopen', $complaint) }}" class="space-y-3">
                        @csrf
                        <x-ui.textarea label="Reason for Reopening" name="reason" rows="2" placeholder="Describe the recurring issue..." required />
                        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full justify-center">Reopen Complaint</x-ui.button>
                    </form>
                </x-ui.card>
            @endcan
        </div>
    </div>

    <x-ui.billing-pdf-modal />
</x-layouts.app>
