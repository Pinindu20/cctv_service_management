<x-layouts.app title="Customer Management" subtitle="Search, filter, create, and manage customer accounts and worksites">
    @php $routePrefix = $routePrefix ?? 'admin'; @endphp
    <x-slot:headerActions>
        <x-ui.button :href="route($routePrefix.'.customers.create')" variant="primary" size="sm" icon="user-plus">
            New Customer
        </x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        <x-ui.card>
            <form method="GET" action="{{ route($routePrefix.'.customers.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Code, name, company, phone..." />

                <x-ui.select
                    label="Customer Type"
                    name="customer_type"
                    :options="['individual' => 'Individual', 'business' => 'Business']"
                    :selected="$type"
                    placeholder="All types"
                />

                <x-ui.select
                    label="Account Status"
                    name="status"
                    :options="['active' => 'Active', 'inactive' => 'Deactivated']"
                    :selected="$status"
                    placeholder="All statuses"
                />

                <x-ui.select
                    label="Worksite District"
                    name="district_id"
                    :options="$districts->pluck('name', 'id')->all()"
                    :selected="$districtId"
                    placeholder="All districts"
                />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route($routePrefix.'.customers.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($customers->isEmpty())
            <x-ui.empty-state icon="users" title="No Customers Found" description="Create a new customer or adjust your search filters.">
                <x-ui.button :href="route($routePrefix.'.customers.create')" variant="primary" size="sm" icon="user-plus">Create Customer</x-ui.button>
            </x-ui.empty-state>
        @else
            <x-ui.table title="Customers" subtitle="{{ $customers->total() }} total customers">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Code</th>
                        <th class="px-5 py-3">Customer</th>
                        <th class="px-5 py-3">Type / Company</th>
                        <th class="px-5 py-3">Worksites &amp; Tickets</th>
                        <th class="px-5 py-3 text-right">Outstanding</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($customers as $customer)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5 font-mono text-xs font-semibold text-brand-700">
                            {{ $customer->customer_code }}
                        </td>
                        <td class="px-5 py-3.5">
                            <a href="{{ route($routePrefix.'.customers.outstanding', $customer) }}" class="font-semibold text-navy-900 hover:text-brand-600 hover:underline">
                                {{ $customer->user->name }}
                            </a>
                            <p class="text-xs text-slate-500">{{ $customer->user->email }} · {{ $customer->user->phone }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-sm">
                            <x-ui.badge variant="neutral">{{ $customer->customer_type?->label() }}</x-ui.badge>
                            @if ($customer->company_name)
                                <span class="block text-xs text-slate-500 mt-1">{{ $customer->company_name }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-600">
                            <span class="font-medium text-navy-900">{{ $customer->worksites_count }}</span> worksites ·
                            <span class="font-medium text-navy-900">{{ $customer->complaints_count }}</span> complaints
                        </td>
                        <td class="px-5 py-3.5 text-right text-xs">
                            @php $outstanding = round((float) ($customer->invoices_sum_remaining_amount ?? 0) + (float) ($customer->existing_outstanding_remaining ?? 0), 2); @endphp
                            <a href="{{ route($routePrefix.'.customers.outstanding', $customer) }}" class="font-mono font-bold {{ $outstanding > 0 ? 'text-amber-700 hover:text-amber-800' : 'text-emerald-700 hover:text-emerald-800' }} hover:underline">
                                {{ number_format($outstanding, 2) }}
                            </a>
                            <span class="block text-[10px] text-slate-400">{{ $customer->invoices_count ?? 0 }} invoice(s)</span>
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$customer->user->is_active ? 'success' : 'danger'" dot>
                                {{ $customer->user->is_active ? 'Active' : 'Deactivated' }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button :href="route($routePrefix.'.customers.show', $customer)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                <x-ui.button :href="route($routePrefix.'.customers.edit', $customer)" size="xs" variant="outline" icon="pencil">Edit</x-ui.button>
                                @if ($customer->user->is_active)
                                    <form method="POST" action="{{ route($routePrefix.'.customers.deactivate', $customer) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="danger" icon="user-x">Deactivate</x-ui.button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route($routePrefix.'.customers.activate', $customer) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="secondary" icon="user-check">Activate</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $customers->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>
</x-layouts.app>
