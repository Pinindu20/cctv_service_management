<x-layouts.app title="Technician Positions" subtitle="Define technical designations, skill tiers, and active status">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6" x-data="{ editAction: '', editName: '', editCode: '', editLevel: 1, editDesc: '' }">
        <x-ui.card title="Add Technician Position">
            <form method="POST" action="{{ route('admin.positions.store') }}" class="space-y-3.5">
                @csrf
                <x-ui.input label="Position Name" name="name" placeholder="e.g., Senior CCTV Technician" required />
                <x-ui.input label="Code" name="code" placeholder="e.g., SR_CCTV_TECH" required />
                <x-ui.select label="Skill Level (1-5)" name="level" :options="[1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3', 4 => 'Level 4', 5 => 'Level 5']" selected="2" required />
                <x-ui.textarea label="Description (Optional)" name="description" rows="2" />
                <input type="hidden" name="is_active" value="1" />
                <x-ui.button type="submit" variant="primary" icon="plus" class="w-full">Add Position</x-ui.button>
            </form>
        </x-ui.card>

        <div class="lg:col-span-2">
            <x-ui.table title="Configured Positions" subtitle="{{ $positions->count() }} designations">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Position</th>
                        <th class="px-5 py-3">Level</th>
                        <th class="px-5 py-3">Technicians</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>
                @foreach ($positions as $position)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <p class="font-semibold text-navy-900">{{ $position->name }}</p>
                            <p class="font-mono text-xs text-slate-500">{{ $position->code }}</p>
                        </td>
                        <td class="px-5 py-3.5 text-sm">Level {{ $position->level }}</td>
                        <td class="px-5 py-3.5 text-sm">{{ $position->technicians_count }}</td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$position->is_active ? 'success' : 'neutral'" dot>
                                {{ $position->is_active ? 'Active' : 'Inactive' }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button
                                    size="xs"
                                    variant="outline"
                                    icon="pencil"
                                    x-on:click="editAction = '{{ route('admin.positions.update', $position) }}'; editName = '{{ addslashes($position->name) }}'; editCode = '{{ addslashes($position->code) }}'; editLevel = {{ $position->level }}; editDesc = '{{ addslashes((string) $position->description) }}'; $dispatch('open-modal', 'edit-position-modal')"
                                >
                                    Edit
                                </x-ui.button>
                                <form method="POST" action="{{ route('admin.positions.toggle', $position) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-ui.button type="submit" size="xs" :variant="$position->is_active ? 'danger' : 'secondary'">
                                        {{ $position->is_active ? 'Deactivate' : 'Activate' }}
                                    </x-ui.button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </div>

        <x-ui.modal name="edit-position-modal" title="Edit Technician Position" maxWidth="md">
            <form method="POST" :action="editAction" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input label="Position Name" name="name" x-model="editName" required />
                <x-ui.input label="Code" name="code" x-model="editCode" required />
                <x-ui.select label="Skill Level" name="level" :options="[1 => 'Level 1', 2 => 'Level 2', 3 => 'Level 3', 4 => 'Level 4', 5 => 'Level 5']" x-model="editLevel" required />
                <x-ui.textarea label="Description" name="description" rows="2" x-model="editDesc" />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'edit-position-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
