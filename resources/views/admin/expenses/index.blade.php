<x-layouts.app title="Expenses Catalog" subtitle="Manage transport, labor, inspection, and other job-related expenses">
    <div
        class="grid grid-cols-1 lg:grid-cols-3 gap-6"
        x-data="{
            editAction: '',
            editName: '',
            editPrice: '',
            editDescription: '',
        }"
    >
        {{-- Add Expense Form --}}
        <div>
            <x-ui.card title="Add Expense" subtitle="Add a new item to the standard expenses dropdown">
                <form method="POST" action="{{ route('admin.expenses.store') }}" class="space-y-3.5">
                    @csrf
                    <x-ui.input label="Expense Name" name="name" :value="old('name')" placeholder="e.g., Transport & Fuel Charge" required />
                    <x-ui.input label="Default Price" name="default_price" type="number" step="0.01" min="0" :value="old('default_price')" placeholder="0.00" required />
                    <x-ui.textarea label="Description (Optional)" name="description" rows="2" placeholder="Typical usage or calculation note...">{{ old('description') }}</x-ui.textarea>
                    <input type="hidden" name="is_active" value="1" />
                    <x-ui.button type="submit" variant="primary" icon="plus" class="w-full justify-center">Add Expense</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Expenses Catalog Table --}}
        <div class="lg:col-span-2 space-y-4">
            <x-ui.card>
                <form method="GET" action="{{ route('admin.expenses.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Expense name or description..." />
                    <x-ui.select
                        label="Status"
                        name="status"
                        :options="['active' => 'Active', 'inactive' => 'Inactive']"
                        :selected="$statusFilter"
                        placeholder="All statuses"
                    />
                    <div class="flex items-center gap-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                        <x-ui.button :href="route('admin.expenses.index')" variant="outline" size="md">Reset</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($expenses->isEmpty())
                <x-ui.empty-state icon="receipt" title="No Expenses Found" description="Add expenses using the form on the left so technicians can select them during job execution." />
            @else
                <x-ui.table title="Configured Expenses" subtitle="{{ $expenses->count() }} expense(s)">
                    <x-slot:head>
                        <tr>
                            <th class="px-5 py-3">Expense Name</th>
                            <th class="px-5 py-3">Default Price</th>
                            <th class="px-5 py-3">Uses</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($expenses as $expense)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-navy-900">{{ $expense->name }}</p>
                                @if ($expense->description)
                                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-1">{{ $expense->description }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-sm text-slate-700">
                                {{ $expense->default_price !== null ? number_format((float) $expense->default_price, 2) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-sm text-slate-700">{{ $expense->service_report_expenses_count }}</td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge :variant="$expense->is_active ? 'success' : 'neutral'" dot>
                                    {{ $expense->is_active ? 'Active' : 'Inactive' }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <x-ui.button
                                        size="xs"
                                        variant="outline"
                                        icon="pencil"
                                        x-on:click="editAction = '{{ route('admin.expenses.update', $expense) }}'; editName = '{{ addslashes($expense->name) }}'; editPrice = '{{ $expense->default_price !== null ? (string) $expense->default_price : '' }}'; editDescription = '{{ addslashes((string) $expense->description) }}'; $dispatch('open-modal', 'edit-expense-modal')"
                                    >
                                        Edit
                                    </x-ui.button>
                                    <form method="POST" action="{{ route('admin.expenses.toggle', $expense) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" :variant="$expense->is_active ? 'outline' : 'secondary'">
                                            {{ $expense->is_active ? 'Deactivate' : 'Activate' }}
                                        </x-ui.button>
                                    </form>
                                    @if ($expense->service_report_expenses_count === 0)
                                        <form method="POST" action="{{ route('admin.expenses.destroy', $expense) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2"></x-ui.button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </div>

        {{-- Edit Expense Modal --}}
        <x-ui.modal name="edit-expense-modal" title="Edit Expense" maxWidth="md">
            <form method="POST" :action="editAction" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input label="Expense Name" name="name" x-model="editName" required />
                <x-ui.input label="Default Price" name="default_price" type="number" step="0.01" min="0" x-model="editPrice" required />
                <x-ui.textarea label="Description (Optional)" name="description" rows="2" x-model="editDescription" />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'edit-expense-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
