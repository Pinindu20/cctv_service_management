<x-layouts.app title="{{ $technician->user->name }} ({{ $technician->employee_code }})" subtitle="Technician profile, performance statistics, service areas, and availability">
    <x-slot:headerActions>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route('admin.technicians.edit', $technician)" variant="outline" size="sm" icon="pencil">Edit Profile</x-ui.button>
            @if (! $technician->isApproved())
                <form method="POST" action="{{ route('admin.technicians.approve', $technician) }}">
                    @csrf
                    @method('PATCH')
                    <x-ui.button type="submit" variant="primary" size="sm" icon="check">Approve</x-ui.button>
                </form>
            @endif
            @if ($technician->user->is_active)
                <form method="POST" action="{{ route('admin.technicians.suspend', $technician) }}">
                    @csrf
                    @method('PATCH')
                    <x-ui.button type="submit" variant="danger" size="sm" icon="ban">Suspend</x-ui.button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.technicians.reactivate', $technician) }}">
                    @csrf
                    @method('PATCH')
                    <x-ui.button type="submit" variant="secondary" size="sm" icon="rotate-ccw">Reactivate</x-ui.button>
                </form>
            @endif
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        {{-- Performance Statistics --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-4">
            <x-ui.stat-card label="Active Assigned" :value="$stats['active_assigned_complaints']" icon="ticket" tone="brand" />
            <x-ui.stat-card label="Total Assigned" :value="$stats['total_assigned_complaints']" icon="layers" tone="navy" />
            <x-ui.stat-card label="Scheduled Visits" :value="$stats['scheduled_visits']" icon="calendar-clock" tone="brand" />
            <x-ui.stat-card label="In Progress" :value="$stats['in_progress_jobs']" icon="wrench" tone="amber" />
            <x-ui.stat-card label="Completed Jobs" :value="$stats['completed_jobs']" icon="check-circle-2" tone="emerald" />
            <x-ui.stat-card label="Tech Rating" :value="$stats['average_rating'] ? $stats['average_rating'].' / 5' : '—'" icon="star" tone="emerald" helper="{{ $stats['reports_submitted'] }} reports" />
        </div>

        {{-- Profile & Live Tracking Status --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <x-ui.card title="Technician Profile">
                    <div class="flex flex-col sm:flex-row gap-5">
                        @if ($technician->user->avatar_path)
                            <img src="{{ Storage::disk('public')->url($technician->user->avatar_path) }}" alt="{{ $technician->user->name }}" class="w-20 h-20 rounded-2xl object-cover border border-slate-200 shrink-0">
                        @else
                            <div class="w-20 h-20 rounded-2xl bg-brand-50 text-brand-700 font-bold text-xl flex items-center justify-center border border-brand-200 shrink-0">
                                {{ strtoupper(substr($technician->user->name, 0, 2)) }}
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 flex-1 text-sm">
                            <div>
                                <p class="text-xs text-slate-500">Position &amp; Code</p>
                                <p class="font-semibold text-navy-900">{{ $technician->position?->name }} · <span class="font-mono">{{ $technician->employee_code }}</span></p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500">Status</p>
                                <div class="flex flex-wrap gap-1.5 mt-0.5">
                                    <x-ui.badge :variant="$technician->approval_status->badgeVariant()" dot>{{ $technician->approval_status->label() }}</x-ui.badge>
                                    <x-ui.badge :variant="$technician->user->is_active ? 'success' : 'danger'">{{ $technician->user->is_active ? 'Active' : 'Suspended' }}</x-ui.badge>
                                </div>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500">Email / Phone</p>
                                <p class="font-medium text-navy-900">{{ $technician->user->email }} · {{ $technician->user->phone }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500">NIC / Trade Reg.</p>
                                <p class="font-mono text-xs text-navy-900">{{ $technician->nic }} @if($technician->registration_number) · {{ $technician->registration_number }} @endif</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500">Base District / Town</p>
                                <p class="text-slate-700">{{ $technician->district?->name }} / {{ $technician->town?->name }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500">Address</p>
                                <p class="text-slate-700">{{ $technician->address }}</p>
                            </div>
                        </div>
                    </div>
                </x-ui.card>
            </div>

            <x-ui.card title="Live Tracking Status" subtitle="Visible when an active tracking session exists">
                @if ($technician->activeLocationSession && $technician->last_latitude && $technician->last_longitude)
                    <div class="space-y-3 text-sm">
                        <x-ui.badge variant="success" dot pulse>Tracking Session Active</x-ui.badge>
                        <div>
                            <p class="text-xs text-slate-500">Coordinates (UTC Ping)</p>
                            <p class="font-mono text-xs font-semibold text-navy-900 mt-0.5">
                                {{ $technician->last_latitude }}, {{ $technician->last_longitude }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Last Updated (Asia/Colombo)</p>
                            <p class="text-xs text-slate-700 mt-0.5">
                                {{ $technician->last_location_at?->timezone(config('app.timezone'))->format('d M Y, h:i:s A') }}
                            </p>
                        </div>
                        <a
                            href="https://www.google.com/maps/search/?api=1&query={{ $technician->last_latitude }},{{ $technician->last_longitude }}"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-600 hover:underline"
                        >
                            Open Current Location <x-ui.icon name="external-link" class="w-3.5 h-3.5" />
                        </a>
                    </div>
                @else
                    <x-ui.empty-state icon="map-pin-off" title="Tracking Inactive" description="Location coordinates appear here only while the technician has an active GPS tracking session." />
                @endif
            </x-ui.card>
        </div>

        {{-- Service Areas Management --}}
        <div
            class="grid grid-cols-1 lg:grid-cols-3 gap-6"
            x-data="{
                selectedDistrict: '',
                selectedTown: '',
                towns: @js($towns->map(fn ($t) => ['id' => $t->id, 'district_id' => $t->district_id, 'name' => $t->name])->values()),
                get filteredTowns() {
                    if (!this.selectedDistrict) return [];
                    return this.towns.filter(t => String(t.district_id) === String(this.selectedDistrict));
                }
            }"
        >
            <div class="lg:col-span-2">
                <x-ui.card title="Assigned Service Areas ({{ $technician->serviceAreas->count() }})" subtitle="Districts and towns covered by this technician for smart assignment suggestions">
                    @if ($technician->serviceAreas->isEmpty())
                        <x-ui.empty-state icon="map" title="No Service Areas Assigned" description="Assign districts and towns on the right to enable smart dispatch suggestions." />
                    @else
                        <div class="divide-y divide-slate-100 -mx-5 -my-5">
                            @foreach ($technician->serviceAreas as $area)
                                <div class="px-5 py-3 flex items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-navy-900">
                                            {{ $area->district?->name }}
                                            @if ($area->town)
                                                — {{ $area->town->name }}
                                            @else
                                                <span class="text-xs font-normal text-slate-500">(Entire District)</span>
                                            @endif
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        @if ($area->is_primary_area)
                                            <x-ui.badge variant="primary">Primary Area</x-ui.badge>
                                        @endif
                                        <form method="POST" action="{{ route('admin.technicians.service-areas.destroy', [$technician, $area]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Remove</x-ui.button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>
            </div>

            <x-ui.card title="Assign Service Area">
                <form method="POST" action="{{ route('admin.technicians.service-areas.store', $technician) }}" class="space-y-3.5">
                    @csrf
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-navy-900">District</label>
                        <select name="district_id" x-model="selectedDistrict" x-on:change="selectedTown = ''" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900">
                            <option value="">Select district...</option>
                            @foreach ($districts as $district)
                                <option value="{{ $district->id }}">{{ $district->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-navy-900">Town (Optional — blank = whole district)</label>
                        <select name="town_id" x-model="selectedTown" :disabled="!selectedDistrict" class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 disabled:bg-slate-100">
                            <option value="">All towns in district</option>
                            <template x-for="town in filteredTowns" :key="town.id">
                                <option :value="town.id" x-text="town.name"></option>
                            </template>
                        </select>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_primary_area" value="1" class="rounded border-slate-300 text-brand-600">
                        <span>Primary coverage area</span>
                    </label>
                    <x-ui.button type="submit" variant="primary" icon="plus" class="w-full">Add Service Area</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Assigned Complaints & Completed Jobs --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-ui.card title="Assigned Complaints">
                @if ($assignedComplaints->isEmpty())
                    <x-ui.empty-state icon="ticket" title="No Assigned Complaints" description="Complaints assigned to this technician appear here." />
                @else
                    <div class="divide-y divide-slate-100 -mx-5 -my-5">
                        @foreach ($assignedComplaints as $assignment)
                            <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-navy-900 truncate">
                                        <span class="font-mono text-xs text-brand-700">{{ $assignment->complaint?->complaint_number }}</span>
                                        · {{ $assignment->complaint?->title }}
                                    </p>
                                    <p class="text-xs text-slate-500">{{ $assignment->complaint?->worksite?->site_name }}</p>
                                </div>
                                <x-ui.badge :variant="$assignment->is_active ? 'primary' : 'neutral'">{{ $assignment->is_active ? 'Active' : 'Past' }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card title="Completed Jobs & Leave Requests">
                @if ($completedJobs->isEmpty() && $technician->leaves->isEmpty())
                    <x-ui.empty-state icon="clipboard-check" title="No Completed Jobs Yet" description="Completed visits and technician leave requests appear here." />
                @else
                    <div class="space-y-4">
                        @foreach ($completedJobs as $job)
                            <div class="flex items-center justify-between text-sm border-b border-slate-100 pb-2.5">
                                <div>
                                    <p class="font-medium text-navy-900">{{ $job->visit_number }} · {{ $job->worksite?->site_name }}</p>
                                    <p class="text-xs text-slate-500">Report: {{ $job->report?->report_number ?? '—' }} · {{ $job->completed_at?->timezone(config('app.timezone'))->format('d M Y') }}</p>
                                </div>
                                <x-ui.badge variant="success">Completed</x-ui.badge>
                            </div>
                        @endforeach

                        @foreach ($technician->leaves as $leave)
                            <div class="flex items-center justify-between gap-2 text-sm border-b border-slate-100 pb-2.5">
                                <div>
                                    <p class="font-medium text-navy-900">Leave: {{ ucfirst($leave->leave_type) }} ({{ $leave->start_date->format('d M') }} – {{ $leave->end_date->format('d M Y') }})</p>
                                    <p class="text-xs text-slate-500">{{ $leave->reason ?: 'No reason provided' }}</p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <x-ui.badge :variant="$leave->status === 'approved' ? 'success' : ($leave->status === 'pending' ? 'warning' : 'neutral')">{{ ucfirst($leave->status) }}</x-ui.badge>
                                    @if ($leave->status === 'pending')
                                        <form method="POST" action="{{ route('admin.technicians.leaves.approve', $leave) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="xs" variant="primary">Approve</x-ui.button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.technicians.leaves.reject', $leave) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="xs" variant="danger">Reject</x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
