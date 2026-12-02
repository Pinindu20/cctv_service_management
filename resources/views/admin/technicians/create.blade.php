<x-layouts.app title="Create Technician" subtitle="Onboard a new field technician with position, geographic base, and profile image">
    <div
        class="max-w-4xl"
        x-data="{
            selectedDistrict: '{{ old('district_id', '') }}',
            selectedTown: '{{ old('town_id', '') }}',
            towns: @js($towns->map(fn ($t) => ['id' => $t->id, 'district_id' => $t->district_id, 'name' => $t->name])->values()),
            get filteredTowns() {
                if (!this.selectedDistrict) return [];
                return this.towns.filter(t => String(t.district_id) === String(this.selectedDistrict));
            }
        }"
    >
        <x-ui.card title="Technician Onboarding Form">
            <form method="POST" action="{{ route('admin.technicians.store') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Full Name" name="name" icon="user" :value="old('name')" required />
                    <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email')" required />
                    <x-ui.input label="NIC" name="nic" icon="id-card" :value="old('nic')" required />
                    <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone')" required />

                    <x-ui.select
                        label="Technician Position"
                        name="position_id"
                        :options="$positions->pluck('name', 'id')->all()"
                        :selected="old('position_id')"
                        placeholder="Select position..."
                        required
                    />
                    <x-ui.input label="Registration Number (Optional)" name="registration_number" icon="award" :value="old('registration_number')" />

                    <div class="space-y-1.5">
                        <label for="district_id" class="block text-sm font-medium text-navy-900">District <span class="text-rose-500">*</span></label>
                        <select id="district_id" name="district_id" x-model="selectedDistrict" x-on:change="selectedTown = ''" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            <option value="">Select district...</option>
                            @foreach ($districts as $district)
                                <option value="{{ $district->id }}">{{ $district->name }}</option>
                            @endforeach
                        </select>
                        @error('district_id')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="town_id" class="block text-sm font-medium text-navy-900">Town <span class="text-rose-500">*</span></label>
                        <select id="town_id" name="town_id" x-model="selectedTown" :disabled="!selectedDistrict" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20 disabled:bg-slate-100">
                            <option value="">Select town...</option>
                            <template x-for="town in filteredTowns" :key="town.id">
                                <option :value="town.id" x-text="town.name" :selected="String(town.id) === String(selectedTown)"></option>
                            </template>
                        </select>
                        @error('town_id')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <x-ui.textarea label="Address" name="address" rows="2" required>{{ old('address') }}</x-ui.textarea>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Password" name="password" type="password" icon="lock" required />
                    <x-ui.input label="Confirm Password" name="password_confirmation" type="password" icon="lock" required />
                </div>

                <div class="space-y-1.5">
                    <label for="avatar" class="block text-sm font-medium text-navy-900">Profile Image (Optional)</label>
                    <input id="avatar" name="avatar" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100" />
                    @error('avatar')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap gap-5 pt-1">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="approve_immediately" value="1" checked class="rounded border-slate-300 text-brand-600">
                        <span>Approve Immediately</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="mark_email_verified" value="1" checked class="rounded border-slate-300 text-brand-600">
                        <span>Mark Email Verified</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-brand-600">
                        <span>Account Active</span>
                    </label>
                </div>

                <div class="pt-3 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.technicians.index')" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Create Technician</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
