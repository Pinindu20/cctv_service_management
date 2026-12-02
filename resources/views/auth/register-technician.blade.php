<x-layouts.guest title="Technician Registration" maxWidth="xl">
    <div
        class="space-y-5"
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
        <div>
            <x-ui.badge variant="warning" dot>Requires Admin Approval</x-ui.badge>
            <h1 class="text-xl font-bold text-navy-950 mt-2">Technician Application</h1>
            <p class="text-xs text-slate-500 mt-1">
                Submit your technical profile. Once verified and approved by an administrator, you can accept complaints and start maintenance jobs.
            </p>
        </div>

        <form method="POST" action="{{ route('register.technician.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-ui.input label="Full Name" name="name" icon="user" :value="old('name')" required autofocus />
                <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email')" required />

                <x-ui.input label="NIC Number" name="nic" icon="id-card" :value="old('nic')" placeholder="e.g., 199512345678 or 951234567V" required />
                <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone')" placeholder="0771234567" required />

                <x-ui.select
                    label="Technician Position"
                    name="position_id"
                    :options="$positions->pluck('name', 'id')->all()"
                    :selected="old('position_id')"
                    placeholder="Select position..."
                    required
                />

                <x-ui.input
                    label="Registration Number (Optional)"
                    name="registration_number"
                    icon="award"
                    :value="old('registration_number')"
                    placeholder="NVQ / Trade Reg. No."
                />

                <div class="space-y-1.5">
                    <label for="district_id" class="block text-sm font-medium text-navy-900">
                        District <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="district_id"
                        name="district_id"
                        x-model="selectedDistrict"
                        x-on:change="selectedTown = ''"
                        required
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    >
                        <option value="">Select district...</option>
                        @foreach ($districts as $district)
                            <option value="{{ $district->id }}">{{ $district->name }}</option>
                        @endforeach
                    </select>
                    @error('district_id')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="town_id" class="block text-sm font-medium text-navy-900">
                        Town <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="town_id"
                        name="town_id"
                        x-model="selectedTown"
                        :disabled="!selectedDistrict"
                        required
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20 disabled:bg-slate-100"
                    >
                        <option value="">Select town...</option>
                        <template x-for="town in filteredTowns" :key="town.id">
                            <option :value="town.id" x-text="town.name" :selected="String(town.id) === String(selectedTown)"></option>
                        </template>
                    </select>
                    @error('town_id')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <x-ui.textarea label="Residential / Base Address" name="address" rows="2" required>{{ old('address') }}</x-ui.textarea>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-ui.input label="Password" name="password" type="password" icon="lock" required />
                <x-ui.input label="Confirm Password" name="password_confirmation" type="password" icon="lock" required />
            </div>

            <x-ui.button type="submit" variant="navy" size="lg" icon="hard-hat" class="w-full">
                Submit Technician Registration
            </x-ui.button>
        </form>

        <div class="pt-4 border-t border-slate-100 text-center text-xs text-slate-500">
            Already have an account?
            <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Sign in</a>
        </div>
    </div>
</x-layouts.guest>
