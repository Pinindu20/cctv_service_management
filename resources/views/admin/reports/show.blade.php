<x-layouts.app :title="$report->report_number.' — Service Report'" subtitle="Full field execution breakdown, materials, photographs, and downloadable PDF">
    @php
        $tz = config('app.timezone', 'Asia/Colombo');
        $visit = $report->serviceVisit;
        $complaint = $visit?->complaint;
        $beforePhotos = $report->attachments->where('photo_category', 'before');
        $afterPhotos = $report->attachments->where('photo_category', 'after');
    @endphp

    <x-slot:headerActions>
        <x-ui.button :href="route('admin.reports.index')" variant="outline" size="sm" icon="arrow-left">Back to Reports</x-ui.button>
        <x-ui.button :href="route('admin.reports.pdf', $report)" variant="primary" size="sm" icon="file-down">Download PDF Report</x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        <x-ui.card title="Report Summary: {{ $report->report_number }}">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs">
                <div>
                    <p class="text-slate-400 uppercase font-semibold">Complaint</p>
                    <p class="font-mono font-bold text-brand-700 mt-0.5">{{ $complaint?->complaint_number }}</p>
                    <p class="text-navy-900 font-medium">{{ $complaint?->title }}</p>
                </div>
                <div>
                    <p class="text-slate-400 uppercase font-semibold">Customer &amp; Worksite</p>
                    <p class="font-semibold text-navy-900 mt-0.5">{{ $complaint?->customer?->user?->name }}</p>
                    <p class="text-slate-600">{{ $visit?->worksite?->site_name }} ({{ $visit?->worksite?->district?->name }})</p>
                </div>
                <div>
                    <p class="text-slate-400 uppercase font-semibold">Technician</p>
                    <p class="font-semibold text-navy-900 mt-0.5">{{ $report->technician_name_snapshot }}</p>
                    <p class="text-slate-600">{{ $report->technician?->employee_code }}</p>
                </div>
                <div>
                    <p class="text-slate-400 uppercase font-semibold">Visit Timing ({{ $tz }})</p>
                    <p class="text-slate-700 mt-0.5">Date: {{ $visit?->scheduled_start_at?->timezone($tz)->format('d M Y') ?? '—' }}</p>
                    <p class="text-slate-600">Arrived: {{ $visit?->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }} &middot; Start: {{ $visit?->started_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                    <p class="text-slate-600">Completed: {{ $visit?->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}</p>
                </div>
            </div>

            <div class="mt-5 pt-4 border-t border-slate-100 space-y-3 text-sm">
                <div><span class="font-semibold text-navy-900">Problem Description:</span> <p class="text-slate-700 mt-0.5">{{ $report->problem_description }}</p></div>
                @if ($report->problems_identified)
                    <div><span class="font-semibold text-navy-900">Problems Identified:</span> <p class="text-slate-700 mt-0.5">{{ $report->problems_identified }}</p></div>
                @endif
                <div><span class="font-semibold text-navy-900">Work Performed:</span> <p class="text-slate-700 mt-0.5 whitespace-pre-line">{{ $report->work_performed }}</p></div>
                @if ($report->replaced_equipment)
                    <div><span class="font-semibold text-navy-900">Replaced Equipment:</span> <p class="text-slate-700 mt-0.5">{{ $report->replaced_equipment }}</p></div>
                @endif
                @if ($report->additional_notes)
                    <div><span class="font-semibold text-navy-900">Additional Notes:</span> <p class="text-slate-700 mt-0.5">{{ $report->additional_notes }}</p></div>
                @endif
            </div>
        </x-ui.card>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-ui.card title="Before Images ({{ $beforePhotos->count() }})">
                @forelse ($beforePhotos as $photo)
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-100 last:border-0 text-xs">
                        <span class="font-medium text-navy-900 truncate">{{ $photo->original_name }}</span>
                        <x-ui.button :href="route('admin.reports.photos.view', [$report, $photo])" target="_blank" size="xs" variant="outline" icon="eye">View Photo</x-ui.button>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 italic">No before images attached.</p>
                @endforelse
            </x-ui.card>

            <x-ui.card title="After Images ({{ $afterPhotos->count() }})">
                @forelse ($afterPhotos as $photo)
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-slate-100 last:border-0 text-xs">
                        <span class="font-medium text-navy-900 truncate">{{ $photo->original_name }}</span>
                        <x-ui.button :href="route('admin.reports.photos.view', [$report, $photo])" target="_blank" size="xs" variant="outline" icon="eye">View Photo</x-ui.button>
                    </div>
                @empty
                    <p class="text-xs text-slate-500 italic">No after images attached.</p>
                @endforelse
            </x-ui.card>
        </div>

        <x-ui.table title="Used Materials" subtitle="{{ $report->materials->count() }} item(s)">
            <x-slot:head>
                <tr>
                    <th class="px-5 py-3">Material Name</th>
                    <th class="px-5 py-3">Part Code</th>
                    <th class="px-5 py-3">Quantity</th>
                    <th class="px-5 py-3">Notes</th>
                </tr>
            </x-slot:head>
            @forelse ($report->materials as $material)
                <tr>
                    <td class="px-5 py-3 text-sm font-medium text-navy-900">{{ $material->material_name }}</td>
                    <td class="px-5 py-3 text-xs font-mono text-slate-600">{{ $material->part_code ?: '—' }}</td>
                    <td class="px-5 py-3 text-xs">{{ number_format((float) $material->quantity, 2) }} {{ $material->unit }}</td>
                    <td class="px-5 py-3 text-xs text-slate-600">{{ $material->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="px-5 py-6 text-center text-xs text-slate-500">No materials recorded on this report.</td>
                </tr>
            @endforelse
        </x-ui.table>
    </div>
</x-layouts.app>
