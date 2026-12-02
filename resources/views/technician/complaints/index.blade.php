<x-layouts.app title="Field Complaints Queue" subtitle="Claim available open complaints first or manage your actively assigned service jobs">
    <div id="nw-technician-queue" data-ajax-links class="space-y-6">
        @if (! $technician->isApproved())
            <x-ui.alert variant="warning" title="Approval Pending">
                Your technician account is currently awaiting admin approval. Once approved, you can view and accept open complaints.
            </x-ui.alert>
        @endif

        {{-- Section 1 (Top): Available Complaints Open for Acceptance (Emerald Theme) --}}
        @if ($technician->isApproved())
            <section class="rounded-2xl border-2 border-emerald-200 bg-emerald-50/35 p-4 sm:p-5 space-y-4 shadow-2xs">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                            <x-ui.icon name="inbox" class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-bold text-emerald-950">Available Complaints Open for Acceptance</h2>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                    {{ $availableComplaints->total() }} Open
                                </span>
                            </div>
                            <p class="text-xs text-emerald-800/80">Unclaimed customer complaints ready for technician acceptance</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <x-ui.button :href="route('technician.complaints.index')" size="xs" :variant="! $areaOnly ? 'secondary' : 'outline'">All Open</x-ui.button>
                        <x-ui.button :href="route('technician.complaints.index', ['area_only' => 1])" size="xs" :variant="$areaOnly ? 'secondary' : 'outline'">My Service Areas Only</x-ui.button>
                    </div>
                </div>

                @if ($availableComplaints->isEmpty())
                    <x-ui.empty-state icon="inbox" title="No Open Complaints Available" description="No unassigned complaints are currently marked open for technician self-acceptance." />
                @else
                    <x-ui.table
                        title="Open Pool"
                        subtitle="{{ $availableComplaints->total() }} claimable complaint(s)"
                        headClass="bg-emerald-100/75 text-emerald-900"
                        titleClass="text-emerald-950"
                        class="border-emerald-200 border-t-4 border-t-emerald-500"
                    >
                        <x-slot:head>
                            <tr>
                                <th class="px-5 py-3">Ticket</th>
                                <th class="px-5 py-3">Worksite Location</th>
                                <th class="px-5 py-3">Category / Service</th>
                                <th class="px-5 py-3">Priority</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3 text-right">Action</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($availableComplaints as $complaint)
                            <tr class="hover:bg-emerald-50/60 transition-colors">
                                <td class="px-5 py-3.5">
                                    <a href="{{ route('technician.complaints.show', $complaint) }}" class="font-mono text-xs font-semibold text-emerald-700 hover:underline">
                                        {{ $complaint->complaint_number }}
                                    </a>
                                    <p class="font-medium text-navy-900 text-sm">{{ $complaint->title }}</p>
                                </td>
                                <td class="px-5 py-3.5 text-xs">
                                    <p class="font-medium text-navy-900">{{ $complaint->worksite?->site_name }}</p>
                                    <p class="text-slate-500">{{ $complaint->worksite?->district?->name }} / {{ $complaint->worksite?->town?->name }}</p>
                                </td>
                                <td class="px-5 py-3.5 text-xs">
                                    <p class="font-medium text-slate-800">{{ $complaint->category?->name }}</p>
                                    <p class="text-slate-500">{{ $complaint->serviceType?->name }}</p>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-semibold">{{ $complaint->priority?->name }}</td>
                                <td class="px-5 py-3.5">
                                    <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>{{ $complaint->current_status->label() }}</x-ui.badge>
                                </td>
                                <td class="px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <x-ui.button :href="route('technician.complaints.show', $complaint)" size="xs" variant="outline">Inspect</x-ui.button>
                                        <form method="POST" action="{{ route('technician.complaints.accept', $complaint) }}">
                                            @csrf
                                            <x-ui.button type="submit" size="xs" variant="secondary" icon="check">Accept</x-ui.button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        @if ($availableComplaints->hasPages())
                            <x-slot:pagination>{{ $availableComplaints->links() }}</x-slot:pagination>
                        @endif
                    </x-ui.table>
                @endif
            </section>
        @endif

        {{-- Section 2 (Bottom): My Assigned Complaints (Brand Blue Theme) --}}
        <section class="rounded-2xl border-2 border-brand-200 bg-brand-50/30 p-4 sm:p-5 space-y-4 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-brand-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <x-ui.icon name="briefcase" class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-brand-950">My Assigned Complaints</h2>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-brand-100 text-brand-800 border border-brand-300">
                                {{ $assignedComplaints->total() }} Assigned
                            </span>
                        </div>
                        <p class="text-xs text-brand-800/80">Jobs currently assigned to you for scheduling and field execution</p>
                    </div>
                </div>
            </div>

            <x-ui.table
                title="Active Assignments"
                subtitle="{{ $assignedComplaints->total() }} active assignment(s)"
                headClass="bg-brand-100/75 text-brand-950"
                titleClass="text-brand-950"
                class="border-brand-200 border-t-4 border-t-brand-600"
            >
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Ticket</th>
                        <th class="px-5 py-3">Customer &amp; Worksite</th>
                        <th class="px-5 py-3">Category / Service</th>
                        <th class="px-5 py-3">Priority</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </x-slot:head>
                @forelse ($assignedComplaints as $complaint)
                    <tr class="hover:bg-brand-50/60 transition-colors">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('technician.complaints.show', $complaint) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">
                                {{ $complaint->complaint_number }}
                            </a>
                            <p class="font-medium text-navy-900 text-sm">{{ $complaint->title }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-navy-900">{{ $complaint->customer?->user?->name }}</p>
                            <p class="text-slate-500">{{ $complaint->worksite?->site_name }} ({{ $complaint->worksite?->district?->name }} / {{ $complaint->worksite?->town?->name }})</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-slate-800">{{ $complaint->category?->name }}</p>
                            <p class="text-slate-500">{{ $complaint->serviceType?->name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-semibold">{{ $complaint->priority?->name }}</td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>{{ $complaint->current_status->label() }}</x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <x-ui.button :href="route('technician.complaints.show', $complaint)" size="xs" variant="primary" icon="eye">Open Job</x-ui.button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-500">
                            You do not have any actively assigned complaints right now.
                        </td>
                    </tr>
                @endforelse
                @if ($assignedComplaints->hasPages())
                    <x-slot:pagination>{{ $assignedComplaints->links() }}</x-slot:pagination>
                @endif
            </x-ui.table>
        </section>
    </div>
</x-layouts.app>
