<x-layouts.app title="Complaint History" subtitle="Submit and track all CCTV & network complaints across your worksites">
    <x-slot:headerActions>
        <x-ui.button :href="route('customer.complaints.create')" variant="primary" size="sm" icon="plus">
            Submit New Complaint
        </x-ui.button>
    </x-slot:headerActions>

    <div data-ajax-links class="space-y-6">
        <x-ui.card>
            <form method="GET" action="{{ route('customer.complaints.index') }}" class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-64">
                    <x-ui.input label="Search Ticket" name="search" :value="$search ?? ''" placeholder="CMP number or title..." />
                </div>
                <div class="w-full sm:w-64">
                    <x-ui.select
                        label="Filter by Status"
                        name="status"
                        :options="collect(\App\Enums\ComplaintStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                        :selected="$status"
                        placeholder="All statuses"
                    />
                </div>
                <x-ui.button type="submit" variant="primary" size="md" icon="filter">Apply</x-ui.button>
                <x-ui.button :href="route('customer.complaints.index')" variant="outline" size="md">Reset</x-ui.button>
            </form>
        </x-ui.card>

        @if ($complaints->isEmpty())
            <x-ui.empty-state icon="ticket" title="No Complaints Found" description="Your submitted service complaints and resolution statuses will appear here." />
        @else
            <x-ui.table title="Complaints" subtitle="{{ $complaints->total() }} records">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Ticket</th>
                        <th class="px-5 py-3">Worksite</th>
                        <th class="px-5 py-3">Category / Service</th>
                        <th class="px-5 py-3">Priority</th>
                        <th class="px-5 py-3">Assigned Technician</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Logged At</th>
                        <th class="px-5 py-3 text-right">Details</th>
                    </tr>
                </x-slot:head>
                @foreach ($complaints as $complaint)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('customer.complaints.show', $complaint) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">
                                {{ $complaint->complaint_number }}
                            </a>
                            <p class="font-medium text-navy-900 text-sm">{{ $complaint->title }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-sm">{{ $complaint->worksite?->site_name }}</td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-slate-800">{{ $complaint->category?->name }}</p>
                            <p class="text-slate-500">{{ $complaint->serviceType?->name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-semibold">{{ $complaint->priority?->name }}</td>
                        <td class="px-5 py-3.5 text-xs">
                            @if ($complaint->activeAssignment?->technician)
                                <p class="font-medium text-navy-900">{{ $complaint->activeAssignment->technician->user?->name }}</p>
                                <p class="text-slate-500">{{ $complaint->activeAssignment->technician->user?->phone }}</p>
                            @else
                                <span class="text-slate-400 italic">Pending assignment</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>{{ $complaint->current_status->label() }}</x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-500">{{ $complaint->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</td>
                        <td class="px-5 py-3.5 text-right">
                            <x-ui.button :href="route('customer.complaints.show', $complaint)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                        </td>
                    </tr>
                @endforeach
                <x-slot:pagination>
                    {{ $complaints->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
