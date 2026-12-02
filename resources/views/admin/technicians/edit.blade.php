<x-layouts.app title="Edit Technician {{ $technician->employee_code }}" subtitle="Update technician profile details, position, and profile image">
    <div
        class="max-w-4xl"
        x-data="{
            selectedDistrict: '{{ old('district_id', $technician->district_id) }}',
            selectedTown: '{{ old('town_id', $technician->town_id) }}',
            towns: @js($towns->map(fn ($t) => ['id' => $t->id, 'district_id' => $t->district_id, 'name' => $t->name])->values()),
            get filteredTowns() {
                return this.towns.filter(t => String(t.district_id) === String(this.selectedDistrict));
            }
        }"
    >
        <x-ui.card title="Edit {{ $technician->user->name }}">
            <form method="POST" action="{{ route('admin.technicians.update', $technician) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Employee Code" name="_employee_code" :value="$technician->employee_code" disabled />
                    <x-ui.input label="Full Name" name="name" icon="user" :value="old('name', $technician->user->name)" required />
                    <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email', $technician->user->email)" required />
                    <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone', $technician->user->phone)" required />
                    <x-ui.input label="NIC" name="nic" icon="id-card" :value="old('nic', $technician->nic)" required />
                    <x-ui.select
                        label="Technician Position"
                        name="position_id"
                        :options="$positions->pluck('name', 'id')->all()"
                        :selected="old('position_id', $technician->position_id)"
                        required
                    />
                    <x-ui.input label="Registration Number (Optional)" name="registration_number" icon="award" :value="old('registration_number', $technician->registration_number)" />

                    <div class="space-y-1.5">
                        <label for="district_id" class="block text-sm font-medium text-navy-900">District</label>
                        <select id="district_id" name="district_id" x-model="selectedDistrict" x-on:change="selectedTown = ''" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            @foreach ($districts as $district)
                                <option value="{{ $district->id }}">{{ $district->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label for="town_id" class="block text-sm font-medium text-navy-900">Town</label>
                        <select id="town_id" name="town_id" x-model="selectedTown" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            <template x-for="town in filteredTowns" :key="town.id">
                                <option :value="town.id" x-text="town.name" :selected="String(town.id) === String(selectedTown)"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <x-ui.textarea label="Address" name="address" rows="2" required>{{ old('address', $technician->address) }}</x-ui.textarea>

                <div class="space-y-1.5">
                    <label for="avatar" class="block text-sm font-medium text-navy-900">Replace Profile Image (Optional)</label>
                    @if ($technician->user->avatar_path)
                        <img src="{{ Storage::disk('public')->url($technician->user->avatar_path) }}" alt="{{ $technician->user->name }}" class="w-16 h-16 rounded-full object-cover border border-slate-200 mb-2">
                    @endif
                    <input id="avatar" name="avatar" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100" />
                    @error('avatar')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_available_for_dispatch" value="1" @checked(old('is_available_for_dispatch', $technician->is_available_for_dispatch)) class="rounded border-slate-300 text-brand-600">
                    <span>Available for dispatch assignments</span>
                </label>

                <div class="pt-3 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.technicians.show', $technician)" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
