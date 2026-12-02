<x-layouts.app title="Districts & Towns" subtitle="Manage operational districts and towns used across customer worksites and technician areas">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6" x-data="{ editDistrictAction: '', editDistrictName: '', editDistrictCode: '', editDistrictActive: true }">
        {{-- Districts Column --}}
        <div class="space-y-6">
            <x-ui.card title="Add District">
                <form method="POST" action="{{ route('admin.districts.store') }}" class="space-y-3.5">
                    @csrf
                    <x-ui.input label="District Name" name="name" placeholder="e.g., Matara" required />
                    <x-ui.input label="Code (Optional)" name="code" placeholder="e.g., MTR" />
                    <input type="hidden" name="is_active" value="1" />
                    <x-ui.button type="submit" variant="primary" icon="plus" class="w-full">Add District</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Districts ({{ $districts->count() }})">
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($districts as $district)
                        <div class="px-5 py-3 flex items-center justify-between gap-2">
                            <a href="{{ route('admin.districts.index', ['district_id' => $district->id]) }}" class="min-w-0 flex-1">
                                <p @class(['text-sm font-semibold truncate', 'text-brand-600' => (string) $selectedDistrictId === (string) $district->id, 'text-navy-900' => (string) $selectedDistrictId !== (string) $district->id])>
                                    {{ $district->name }} @if($district->code) <span class="font-mono text-xs text-slate-400">({{ $district->code }})</span> @endif
                                </p>
                                <p class="text-xs text-slate-500">{{ $district->towns_count }} towns · {{ $district->worksites_count }} worksites</p>
                            </a>
                            <div class="flex items-center gap-1">
                                <x-ui.button
                                    size="xs"
                                    variant="ghost"
                                    icon="pencil"
                                    x-on:click="editDistrictAction = '{{ route('admin.districts.update', $district) }}'; editDistrictName = '{{ addslashes($district->name) }}'; editDistrictCode = '{{ addslashes((string) $district->code) }}'; editDistrictActive = {{ $district->is_active ? 'true' : 'false' }}; $dispatch('open-modal', 'edit-district-modal')"
                                />
                                <form method="POST" action="{{ route('admin.districts.destroy', $district) }}" onsubmit="return confirm('Delete this district?')">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="xs" variant="ghost" icon="trash-2" />
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        </div>

        {{-- Towns Column --}}
        <div class="lg:col-span-2 space-y-6">
            <x-ui.card title="Add Town">
                <form method="POST" action="{{ route('admin.towns.store') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                    @csrf
                    <x-ui.select
                        label="District"
                        name="district_id"
                        :options="$districts->pluck('name', 'id')->all()"
                        :selected="$selectedDistrictId"
                        placeholder="Select district..."
                        required
                    />
                    <x-ui.input label="Town Name" name="name" placeholder="e.g., Weligama" required />
                    <x-ui.input label="Postal Code" name="postal_code" placeholder="81700" />
                    <input type="hidden" name="is_active" value="1" />
                    <x-ui.button type="submit" variant="navy" icon="plus">Add Town</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.table title="Towns Directory" subtitle="{{ $towns->total() }} towns">
                <x-slot:toolbar>
                    <form method="GET" action="{{ route('admin.districts.index') }}" class="flex items-center gap-2">
                        <select name="district_id" onchange="this.form.submit()" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700">
                            <option value="">All Districts</option>
                            @foreach ($districts as $d)
                                <option value="{{ $d->id }}" @selected((string) $selectedDistrictId === (string) $d->id)>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </form>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Town</th>
                        <th class="px-5 py-3">District</th>
                        <th class="px-5 py-3">Postal Code</th>
                        <th class="px-5 py-3">Worksites</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($towns as $town)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3 font-medium text-navy-900">{{ $town->name }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600">{{ $town->district?->name }}</td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $town->postal_code ?: '—' }}</td>
                        <td class="px-5 py-3 text-sm">{{ $town->worksites_count }}</td>
                        <td class="px-5 py-3 text-right">
                            <form method="POST" action="{{ route('admin.towns.destroy', $town) }}" class="inline" onsubmit="return confirm('Delete town?')">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Delete</x-ui.button>
                            </form>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $towns->links() }}
                </x-slot:pagination>
            </x-ui.table>
        </div>

        <x-ui.modal name="edit-district-modal" title="Edit District" maxWidth="sm">
            <form method="POST" :action="editDistrictAction" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input label="District Name" name="name" x-model="editDistrictName" required />
                <x-ui.input label="Code" name="code" x-model="editDistrictCode" />
                <input type="hidden" name="is_active" value="1" />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'edit-district-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary">Save</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
