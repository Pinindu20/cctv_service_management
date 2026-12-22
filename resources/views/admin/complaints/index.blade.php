<x-layouts.app title="Complaint Management" subtitle="Monitor, assign technicians, update priorities, and track complaint lifecycles">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.categories.index')" variant="outline" size="sm" icon="layers">
            Manage Categories &amp; Types
        </x-ui.button>
    </x-slot:headerActions>

    <div data-ajax-links class="space-y-6">
        {{-- Multi-Criteria Filter Form --}}
        <x-ui.card>
            <form method="GET" action="{{ route('admin.complaints.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <x-ui.input label="Search" name="search" :value="$filters['search']" placeholder="Ticket #, title, customer, worksite..." />

                <x-ui.select
                    label="Status"
                    name="status"
                    :options="collect(\App\Enums\ComplaintStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                    :selected="$filters['status']"
                    placeholder="All statuses"
                />

                <x-ui.select
                    label="Category"
                    name="category_id"
                    :options="$categories->pluck('name', 'id')->all()"
                    :selected="$filters['category_id']"
                    placeholder="All categories"
                />

                <x-ui.select
                    label="Priority"
                    name="priority_id"
                    :options="$priorities->pluck('name', 'id')->all()"
                    :selected="$filters['priority_id']"
                    placeholder="All priorities"
                />

                <x-ui.select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($c) => [$c->id => ($c->customer_code.' — '.$c->user?->name)])->all()"
                    :selected="$filters['customer_id']"
                    placeholder="All customers"
                />

                <x-ui.select
                    label="Assigned Technician"
                    name="technician_id"
                    :options="$technicians->mapWithKeys(fn ($t) => [$t->id => ($t->employee_code.' — '.$t->user?->name)])->all()"
                    :selected="$filters['technician_id']"
                    placeholder="All technicians"
                />

                <x-ui.input label="From Date" name="date_from" type="date" :value="$filters['date_from']" />
                <x-ui.input label="To Date" name="date_to" type="date" :value="$filters['date_to']" />

                <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center gap-2 pt-1">
                    <x-ui.button type="submit" variant="primary" size="sm" icon="filter">Apply Filters</x-ui.button>
                    <x-ui.button :href="route('admin.complaints.index')" variant="outline" size="sm">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($complaints->isEmpty())
            <x-ui.empty-state icon="ticket" title="No Complaints Match Filters" description="Adjust your search criteria or wait for customer complaint submissions." />
        @else
            <x-ui.table title="Complaints Queue" subtitle="{{ $complaints->total() }} total complaints">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Complaint</th>
                        <th class="px-5 py-3">Customer &amp; Worksite</th>
                        <th class="px-5 py-3">Category / Type</th>
                        <th class="px-5 py-3">Priority</th>
                        <th class="px-5 py-3">Technician</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Logged At</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </x-slot:head>
                @foreach ($complaints as $complaint)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('admin.complaints.show', $complaint) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">
                                {{ $complaint->complaint_number }}
                            </a>
                            <p class="font-medium text-navy-900 text-sm line-clamp-1">{{ $complaint->title }}</p>
                            @if ($complaint->is_open_for_acceptance)
                                <span class="inline-block mt-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded">
                                    Open for Tech Acceptance
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            @if ($complaint->customer)
                                <a href="{{ route('admin.customers.outstanding', $complaint->customer) }}" class="font-medium text-navy-900 hover:text-brand-600 hover:underline">{{ $complaint->customer->user?->name }}</a>
                            @else
                                <p class="font-medium text-navy-900">—</p>
                            @endif
                            <p class="text-slate-500">{{ $complaint->worksite?->site_name }} ({{ $complaint->worksite?->district?->name }})</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            <p class="font-medium text-slate-800">{{ $complaint->category?->name }}</p>
                            <p class="text-slate-500">{{ $complaint->serviceType?->name }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-semibold">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full" style="background-color: {{ $complaint->priority?->color_hex ?? '#64748b' }}"></span>
                                {{ $complaint->priority?->name }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-xs">
                            @if ($complaint->activeAssignment?->technician)
                                <p class="font-medium text-navy-900">{{ $complaint->activeAssignment->technician->user?->name }}</p>
                                <p class="text-slate-500 font-mono">{{ $complaint->activeAssignment->technician->employee_code }}</p>
                            @else
                                <span class="text-slate-400 italic">Unassigned</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$complaint->current_status->badgeVariant()" dot>
                                {{ $complaint->current_status->label() }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-500">
                            {{ $complaint->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <x-ui.button :href="route('admin.complaints.show', $complaint)" size="xs" variant="outline" icon="eye">
                                Manage
                            </x-ui.button>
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
