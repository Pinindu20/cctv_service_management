<x-layouts.app title="Materials Catalog" subtitle="Manage CCTV & network spare parts, cables, and consumables used during field visits">
    @php $routePrefix = $routePrefix ?? 'admin'; @endphp
    <div
        class="grid grid-cols-1 lg:grid-cols-3 gap-6"
        x-data="{
            editAction: '',
            editName: '',
            editPartCode: '',
            editUnit: 'pcs',
            editCost: '',
            editDescription: '',
        }"
    >
        {{-- Add Material Form --}}
        <div>
            <x-ui.card title="Add Material" subtitle="Add a new item to the standard materials dropdown">
                <form method="POST" action="{{ route($routePrefix.'.materials.store') }}" class="space-y-3.5">
                    @csrf
                    <x-ui.input label="Material Name" name="name" :value="old('name')" placeholder="e.g., Cat6 Outdoor UTP Cable" required />
                    <x-ui.input label="Part Code / SKU (Optional)" name="part_code" :value="old('part_code')" placeholder="e.g., CAB-CAT6-OUT" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input label="Default Unit" name="default_unit" :value="old('default_unit', 'pcs')" placeholder="pcs / meters" required />
                        <x-ui.input label="Default Cost" name="default_unit_cost" type="number" step="0.01" min="0" :value="old('default_unit_cost')" placeholder="0.00" required />
                    </div>
                    <x-ui.textarea label="Description (Optional)" name="description" rows="2" placeholder="Specifications or typical usage...">{{ old('description') }}</x-ui.textarea>
                    <input type="hidden" name="is_active" value="1" />
                    <x-ui.button type="submit" variant="primary" icon="plus" class="w-full justify-center">Add Material</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Materials Catalog Table --}}
        <div class="lg:col-span-2 space-y-4">
            <x-ui.card>
                <form method="GET" action="{{ route($routePrefix.'.materials.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Material name or part code..." />
                    <x-ui.select
                        label="Status"
                        name="status"
                        :options="['active' => 'Active', 'inactive' => 'Inactive']"
                        :selected="$statusFilter"
                        placeholder="All statuses"
                    />
                    <div class="flex items-center gap-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                        <x-ui.button :href="route($routePrefix.'.materials.index')" variant="outline" size="md">Reset</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($materials->isEmpty())
                <x-ui.empty-state icon="package" title="No Materials Found" description="Add materials using the form on the left so technicians can select them during job execution." />
            @else
                <x-ui.table title="Configured Materials" subtitle="{{ $materials->count() }} material(s)">
                    <x-slot:head>
                        <tr>
                            <th class="px-5 py-3">Material &amp; Code</th>
                            <th class="px-5 py-3">Unit</th>
                            <th class="px-5 py-3">Default Cost</th>
                            <th class="px-5 py-3">Uses</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($materials as $material)
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-navy-900">{{ $material->name }}</p>
                                @if ($material->part_code)
                                    <p class="font-mono text-xs text-slate-500">{{ $material->part_code }}</p>
                                @endif
                                @if ($material->description)
                                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-1">{{ $material->description }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-sm text-slate-700">{{ $material->default_unit }}</td>
                            <td class="px-5 py-3.5 text-sm text-slate-700">
                                {{ $material->default_unit_cost !== null ? number_format((float) $material->default_unit_cost, 2) : '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-sm text-slate-700">{{ $material->service_report_materials_count }}</td>
                            <td class="px-5 py-3.5">
                                <x-ui.badge :variant="$material->is_active ? 'success' : 'neutral'" dot>
                                    {{ $material->is_active ? 'Active' : 'Inactive' }}
                                </x-ui.badge>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <x-ui.button
                                        size="xs"
                                        variant="outline"
                                        icon="pencil"
                                        x-on:click="editAction = '{{ route($routePrefix.'.materials.update', $material) }}'; editName = '{{ addslashes($material->name) }}'; editPartCode = '{{ addslashes((string) $material->part_code) }}'; editUnit = '{{ addslashes($material->default_unit) }}'; editCost = '{{ $material->default_unit_cost !== null ? (string) $material->default_unit_cost : '' }}'; editDescription = '{{ addslashes((string) $material->description) }}'; $dispatch('open-modal', 'edit-material-modal')"
                                    >
                                        Edit
                                    </x-ui.button>
                                    <form method="POST" action="{{ route($routePrefix.'.materials.toggle', $material) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" :variant="$material->is_active ? 'outline' : 'secondary'">
                                            {{ $material->is_active ? 'Deactivate' : 'Activate' }}
                                        </x-ui.button>
                                    </form>
                                    @if ($material->service_report_materials_count === 0)
                                        <form method="POST" action="{{ route($routePrefix.'.materials.destroy', $material) }}">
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

        {{-- Edit Material Modal --}}
        <x-ui.modal name="edit-material-modal" title="Edit Material" maxWidth="md">
            <form method="POST" :action="editAction" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input label="Material Name" name="name" x-model="editName" required />
                <x-ui.input label="Part Code / SKU (Optional)" name="part_code" x-model="editPartCode" />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input label="Default Unit" name="default_unit" x-model="editUnit" required />
                    <x-ui.input label="Default Cost" name="default_unit_cost" type="number" step="0.01" min="0" x-model="editCost" required />
                </div>
                <x-ui.textarea label="Description (Optional)" name="description" rows="2" x-model="editDescription" />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'edit-material-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
