<x-layouts.app title="Add Customer Worksite" subtitle="Pin worksite coordinates on the interactive map and assign district & town">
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
        <x-ui.card title="Worksite Details & Map Location">
            <form method="POST" action="{{ route('admin.worksites.store') }}" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.select
                        label="Customer"
                        name="customer_id"
                        :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->customer_code.' — '.$c->user->name])->all()"
                        :selected="old('customer_id', $selectedCustomerId)"
                        placeholder="Select customer..."
                        required
                    />
                    <x-ui.input label="Worksite Name" name="site_name" placeholder="e.g., Head Office, Kandy Warehouse" :value="old('site_name')" required />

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

                <x-ui.map-picker latInputId="latitude" lngInputId="longitude" addrInputId="address_line_1" mapsLinkInputId="google_maps_link" />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input id="address_line_1" label="Full Address" name="address_line_1" :value="old('address_line_1')" required />
                    <x-ui.input label="Contact Number" name="contact_number" type="tel" icon="phone" :value="old('contact_number')" placeholder="0112345678 / 0771234567" />
                    <x-ui.input id="latitude" label="Latitude" name="latitude" type="number" step="0.0000001" :value="old('latitude')" />
                    <x-ui.input id="longitude" label="Longitude" name="longitude" type="number" step="0.0000001" :value="old('longitude')" />
                </div>

                <x-ui.input id="google_maps_link" label="Google Maps Link (Optional — auto-filled from pin)" name="google_maps_link" type="url" icon="external-link" :value="old('google_maps_link')" />
                <x-ui.textarea label="Additional Description (Optional)" name="description" rows="2">{{ old('description') }}</x-ui.textarea>

                <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_primary" value="1" @checked(old('is_primary')) class="rounded border-slate-300 text-brand-600">
                    <span>Set as primary worksite</span>
                </label>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.worksites.index')" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Worksite</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
