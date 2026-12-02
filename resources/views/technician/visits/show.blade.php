<x-layouts.app :title="$visit->visit_number.' — Job Execution'" subtitle="Track arrival, progress updates, before/after photos, materials, and service report">
    @php
        $tz = config('app.timezone', 'Asia/Colombo');
        $beforePhotos = $visit->reportAttachments->where('photo_category', 'before');
        $afterPhotos = $visit->reportAttachments->where('photo_category', 'after');
    @endphp

    <x-slot:headerActions>
        @if ($visit->complaint)
            <x-ui.button :href="route('technician.complaints.show', $visit->complaint)" variant="outline" size="sm" icon="arrow-left">
                Back to Complaint
            </x-ui.button>
        @endif
        @if ($visit->report)
            <x-ui.button :href="route('technician.visits.report.pdf', $visit)" variant="primary" size="sm" icon="file-down">
                Download PDF Report
            </x-ui.button>
        @endif
    </x-slot:headerActions>

    <div data-ajax-links class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- 1. Job Summary & Workflow Stepper --}}
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                    <div class="flex items-center gap-2.5">
                        <span class="font-mono text-sm font-bold text-brand-700 bg-brand-50 px-2.5 py-1 rounded-lg">{{ $visit->visit_number }}</span>
                        <x-ui.badge :variant="$visit->status->badgeVariant()" dot>{{ $visit->status->label() }}</x-ui.badge>
                        @if ($visit->complaint)
                            <span class="font-mono text-xs text-slate-600">{{ $visit->complaint->complaint_number }}</span>
                        @endif
                    </div>
                    <span class="text-xs text-slate-500">
                        Scheduled: {{ $visit->scheduled_start_at?->timezone($tz)->format('d M Y, h:i A') }} &ndash; {{ $visit->scheduled_end_at?->timezone($tz)->format('h:i A') }}
                    </span>
                </div>

                <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <p class="text-slate-400 uppercase font-semibold tracking-wider">Customer &amp; Site</p>
                        <p class="text-sm font-semibold text-navy-900 mt-0.5">{{ $visit->worksite?->site_name }}</p>
                        <p class="text-slate-600">{{ $visit->complaint?->customer?->user?->name }} ({{ $visit->worksite?->contact_number ?: $visit->complaint?->customer?->user?->phone }})</p>
                    </div>
                    <div>
                        <p class="text-slate-400 uppercase font-semibold tracking-wider">Issue</p>
                        <p class="text-sm font-medium text-navy-900 mt-0.5">{{ $visit->complaint?->title }}</p>
                        <p class="text-slate-500">{{ $visit->complaint?->category?->name }} &middot; {{ $visit->complaint?->serviceType?->name }}</p>
                    </div>
                    <div>
                        <p class="text-slate-400 uppercase font-semibold tracking-wider">Field Timestamps ({{ $tz }})</p>
                        <p class="text-slate-600 mt-0.5">En Route: {{ $visit->en_route_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                        <p class="text-slate-600">Arrived: {{ $visit->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                        <p class="text-slate-600">Started: {{ $visit->started_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                        <p class="text-slate-600">Completed: {{ $visit->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                    </div>
                </div>

                {{-- Step Action Buttons --}}
                @if (! $visit->report && $visit->status !== \App\Enums\ServiceVisitStatus::Cancelled)
                    <div class="mt-5 pt-4 border-t border-slate-100 flex flex-wrap gap-3">
                        @if ($visit->status === \App\Enums\ServiceVisitStatus::Scheduled)
                            <form method="POST" action="{{ route('technician.visits.en-route', $visit) }}">
                                @csrf
                                <x-ui.button type="submit" variant="primary" icon="navigation">1. Mark On The Way</x-ui.button>
                            </form>
                        @endif

                        @if (in_array($visit->status, [\App\Enums\ServiceVisitStatus::Scheduled, \App\Enums\ServiceVisitStatus::EnRoute], true))
                            <form method="POST" action="{{ route('technician.visits.arrived', $visit) }}">
                                @csrf
                                <x-ui.button type="submit" variant="secondary" icon="map-pin">2. Mark Arrived</x-ui.button>
                            </form>
                        @endif

                        @if (in_array($visit->status, [\App\Enums\ServiceVisitStatus::Arrived, \App\Enums\ServiceVisitStatus::EnRoute, \App\Enums\ServiceVisitStatus::Scheduled], true))
                            <form method="POST" action="{{ route('technician.visits.start', $visit) }}">
                                @csrf
                                <x-ui.button type="submit" variant="primary" icon="play">3. Start Job</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </x-ui.card>

            {{-- 2. Progress Updates --}}
            <x-ui.card title="Field Progress Updates">
                <div class="space-y-2 mb-4">
                    @forelse ($visit->progress_updates ?? [] as $entry)
                        <div class="rounded-lg border border-slate-200 bg-slate-50/70 px-3.5 py-2 text-xs flex items-start justify-between gap-3">
                            <div>
                                <p class="text-navy-900 font-medium">{{ $entry['note'] ?? '' }}</p>
                                <p class="text-slate-500 mt-0.5">Logged by {{ $entry['by'] ?? 'Technician' }}</p>
                            </div>
                            <span class="text-slate-400 shrink-0">{{ $entry['timestamp'] ?? '' }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No progress updates recorded yet.</p>
                    @endforelse
                </div>

                @if (in_array($visit->status, [\App\Enums\ServiceVisitStatus::Arrived, \App\Enums\ServiceVisitStatus::InProgress], true))
                    <form method="POST" action="{{ route('technician.visits.progress', $visit) }}" class="flex flex-wrap items-end gap-3 pt-3 border-t border-slate-100">
                        @csrf
                        <div class="flex-1 min-w-60">
                            <x-ui.input label="Record Progress Update" name="note" placeholder="e.g. Verified PoE switch port 4 voltage, replacing damaged Cat6 patch cord..." required />
                        </div>
                        <x-ui.button type="submit" variant="outline" size="md" icon="plus">Add Progress</x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            {{-- 3. Before & After Photographs --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <x-ui.card title="Before Photos ({{ $beforePhotos->count() }})">
                    <div class="space-y-2 mb-4">
                        @forelse ($beforePhotos as $photo)
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs">
                                <span class="truncate font-medium text-navy-900">{{ $photo->original_name }}</span>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <x-ui.button :href="route('technician.visits.photos.view', [$visit, $photo])" target="_blank" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                    @if (! $visit->report)
                                        <form method="POST" action="{{ route('technician.visits.photos.destroy', [$visit, $photo]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2"></x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 italic">No before photos uploaded yet.</p>
                        @endforelse
                    </div>

                    @if (! $visit->report && $visit->status !== \App\Enums\ServiceVisitStatus::Cancelled)
                        <form method="POST" action="{{ route('technician.visits.photos.store', $visit) }}" enctype="multipart/form-data" class="space-y-2 pt-3 border-t border-slate-100">
                            @csrf
                            <input type="hidden" name="photo_category" value="before">
                            <input type="file" name="photos[]" multiple required accept=".jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-600">
                            <x-ui.input label="Caption (Optional)" name="caption" placeholder="Before work state..." />
                            <x-ui.button type="submit" size="xs" variant="outline" icon="upload">Upload Before Photos</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>

                <x-ui.card title="After Photos ({{ $afterPhotos->count() }})">
                    <div class="space-y-2 mb-4">
                        @forelse ($afterPhotos as $photo)
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs">
                                <span class="truncate font-medium text-navy-900">{{ $photo->original_name }}</span>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <x-ui.button :href="route('technician.visits.photos.view', [$visit, $photo])" target="_blank" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                    @if (! $visit->report)
                                        <form method="POST" action="{{ route('technician.visits.photos.destroy', [$visit, $photo]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2"></x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 italic">No after photos uploaded yet.</p>
                        @endforelse
                    </div>

                    @if (! $visit->report && $visit->status !== \App\Enums\ServiceVisitStatus::Cancelled)
                        <form method="POST" action="{{ route('technician.visits.photos.store', $visit) }}" enctype="multipart/form-data" class="space-y-2 pt-3 border-t border-slate-100">
                            @csrf
                            <input type="hidden" name="photo_category" value="after">
                            <input type="file" name="photos[]" multiple required accept=".jpg,.jpeg,.png,.webp" class="block w-full text-xs text-slate-600">
                            <x-ui.input label="Caption (Optional)" name="caption" placeholder="Resolved camera feed / rack view..." />
                            <x-ui.button type="submit" size="xs" variant="outline" icon="upload">Upload After Photos</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            </div>

            {{-- 4. Complete Job & Structured Service Report Form OR Submitted Report View --}}
            @if ($visit->report)
                <x-ui.card title="Submitted Service Report: {{ $visit->report->report_number }}">
                    <div class="space-y-3 text-xs">
                        <p><span class="font-semibold text-navy-900">Outcome:</span> {{ ucwords(str_replace('_', ' ', $visit->report->resolution_outcome)) }}</p>
                        <p><span class="font-semibold text-navy-900">Problem Description:</span> {{ $visit->report->problem_description }}</p>
                        <p><span class="font-semibold text-navy-900">Problems Identified:</span> {{ $visit->report->problems_identified ?: '—' }}</p>
                        <p><span class="font-semibold text-navy-900">Work Performed:</span> {{ $visit->report->work_performed }}</p>
                        <p><span class="font-semibold text-navy-900">Replaced Equipment:</span> {{ $visit->report->replaced_equipment ?: '—' }}</p>
                        <p><span class="font-semibold text-navy-900">Additional Notes:</span> {{ $visit->report->additional_notes ?: '—' }}</p>
                    </div>
                </x-ui.card>
            @elseif ($visit->status === \App\Enums\ServiceVisitStatus::InProgress)
                <x-ui.card title="Complete Job & Submit Structured Service Report">
                    <form method="POST" action="{{ route('technician.visits.complete', $visit) }}" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <x-ui.textarea label="Problem Description" name="problem_description" rows="2" required>{{ old('problem_description', $visit->complaint?->description) }}</x-ui.textarea>
                        <x-ui.textarea label="Problems Identified" name="problems_identified" rows="2" placeholder="Root causes found onsite...">{{ old('problems_identified') }}</x-ui.textarea>
                        <x-ui.textarea label="Work Performed" name="work_performed" rows="3" placeholder="Detailed steps performed to restore CCTV / network service..." required>{{ old('work_performed') }}</x-ui.textarea>
                        <x-ui.textarea label="Replaced Equipment" name="replaced_equipment" rows="2" placeholder="Serial/models of any replaced cameras, NVRs, power adapters, switches...">{{ old('replaced_equipment') }}</x-ui.textarea>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <x-ui.select
                                label="Resolution Outcome"
                                name="resolution_outcome"
                                :options="[
                                    'resolved' => 'Resolved',
                                    'partially_resolved' => 'Partially Resolved',
                                    'parts_required' => 'Parts Required',
                                    'escalated' => 'Escalated',
                                    'unresolvable' => 'Unresolvable',
                                ]"
                                selected="resolved"
                                required
                            />
                            <x-ui.input label="Customer Representative Name" name="customer_representative_name" :value="old('customer_representative_name', $visit->complaint?->customer?->user?->name)" />
                            <x-ui.input label="Representative Phone" name="customer_representative_phone" :value="old('customer_representative_phone', $visit->complaint?->customer?->user?->phone)" />
                            <div>
                                <label class="block text-sm font-medium text-navy-900 mb-1">Customer Signature Image (Optional)</label>
                                <input type="file" name="customer_signature" accept=".png,.jpg,.jpeg,.webp" class="block w-full text-xs text-slate-600">
                            </div>
                        </div>

                        <x-ui.textarea label="Additional Notes & Recommendations" name="additional_notes" rows="2" placeholder="Preventive advice or customer handover notes...">{{ old('additional_notes') }}</x-ui.textarea>

                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" name="requires_follow_up" value="1" class="rounded border-slate-300 text-brand-600">
                            <span>Requires scheduled follow-up visit</span>
                        </label>

                        <div class="pt-2 flex justify-end">
                            <x-ui.button type="submit" variant="primary" icon="check-circle-2">Complete Job &amp; Submit Report</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @else
                <x-ui.alert variant="info" title="Start Job to Submit Service Report">
                    Advance the job status using the workflow buttons above (Mark On The Way &rarr; Mark Arrived &rarr; Start Job) to unlock final job completion and service report submission.
                </x-ui.alert>
            @endif
        </div>

        {{-- Right Sidebar: Used Materials & Tracking Policy --}}
        <div class="space-y-6">
            <x-ui.alert variant="info" title="Job-Scoped Location Tracking">
                GPS location sharing operates strictly during active dispatched visits or on-duty sessions and ends automatically when you complete or cancel this job. Telemetry retention: {{ config('service_management.tracking.retention_days', 90) }} days.
            </x-ui.alert>

            <x-ui.card title="Used Materials ({{ $visit->materials->count() }})">
                <div class="space-y-2 mb-4">
                    @forelse ($visit->materials as $material)
                        <div class="flex items-start justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs bg-slate-50/70">
                            <div>
                                <p class="font-semibold text-navy-900">{{ $material->material_name }}</p>
                                <p class="text-slate-600">
                                    {{ number_format((float) $material->quantity, 2) }} {{ $material->unit }}
                                    @if ($material->part_code)
                                        &middot; {{ $material->part_code }}
                                    @endif
                                </p>
                                @if ($material->notes)
                                    <p class="text-slate-500">{{ $material->notes }}</p>
                                @endif
                            </div>
                            @if (! $visit->report)
                                <form method="POST" action="{{ route('technician.visits.materials.destroy', [$visit, $material]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2"></x-ui.button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 italic">No materials logged yet.</p>
                    @endforelse
                </div>

                @if (! $visit->report && $visit->status !== \App\Enums\ServiceVisitStatus::Cancelled)
                    <form method="POST" action="{{ route('technician.visits.materials.store', $visit) }}" class="space-y-3 pt-3 border-t border-slate-100">
                        @csrf
                        <x-ui.input label="Material Name" name="material_name" placeholder="e.g. Cat6 Outdoor UTP Cable" required />
                        <div class="grid grid-cols-2 gap-2">
                            <x-ui.input label="Quantity" name="quantity" type="number" step="0.01" min="0.01" value="1" required />
                            <x-ui.input label="Unit" name="unit" value="pcs" placeholder="pcs / meters" required />
                        </div>
                        <x-ui.input label="Part Code (Optional)" name="part_code" placeholder="SKU / Model" />
                        <x-ui.input label="Notes (Optional)" name="notes" placeholder="Used for gate uplink..." />
                        <x-ui.button type="submit" size="sm" variant="outline" icon="plus" class="w-full justify-center">Add Material</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
