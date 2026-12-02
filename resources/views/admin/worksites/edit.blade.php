<x-layouts.app title="Edit Worksite {{ $worksite->site_code }}" subtitle="Update worksite details and GPS coordinates">
    <div
        class="max-w-4xl"
        x-data="{
            selectedDistrict: '{{ old('district_id', $worksite->district_id) }}',
            selectedTown: '{{ old('town_id', $worksite->town_id) }}',
            towns: @js($towns->map(fn ($t) => ['id' => $t->id, 'district_id' => $t->district_id, 'name' => $t->name])->values()),
            get filteredTowns() {
                return this.towns.filter(t => String(t.district_id) === String(this.selectedDistrict));
            }
        }"
    >
        <x-ui.card title="Edit {{ $worksite->site_name }}">
            <form method="POST" action="{{ route('admin.worksites.update', $worksite) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Customer" name="_customer" :value="$worksite->customer->customer_code.' — '.$worksite->customer->user->name" disabled />
                    <x-ui.input label="Worksite Name" name="site_name" :value="old('site_name', $worksite->site_name)" required />

                    <div class="space-y-1.5">
                        <label for="district_id" class="block text-sm font-medium text-navy-900">District <span class="text-rose-500">*</span></label>
                        <select id="district_id" name="district_id" x-model="selectedDistrict" x-on:change="selectedTown = ''" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            @foreach ($districts as $district)
                                <option value="{{ $district->id }}">{{ $district->name }}</option>
                            @endforeach
                        </select>
                        @error('district_id')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="town_id" class="block text-sm font-medium text-navy-900">Town <span class="text-rose-500">*</span></label>
                        <select id="town_id" name="town_id" x-model="selectedTown" required class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            <template x-for="town in filteredTowns" :key="town.id">
                                <option :value="town.id" x-text="town.name" :selected="String(town.id) === String(selectedTown)"></option>
                            </template>
                        </select>
                        @error('town_id')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <x-ui.map-picker latInputId="latitude" lngInputId="longitude" addrInputId="address_line_1" mapsLinkInputId="google_maps_link" />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input id="address_line_1" label="Full Address" name="address_line_1" :value="old('address_line_1', $worksite->address_line_1)" required />
                    <x-ui.input label="Contact Number" name="contact_number" type="tel" icon="phone" :value="old('contact_number', $worksite->contact_number)" />
                    <x-ui.input id="latitude" label="Latitude" name="latitude" type="number" step="0.0000001" :value="old('latitude', $worksite->latitude)" />
                    <x-ui.input id="longitude" label="Longitude" name="longitude" type="number" step="0.0000001" :value="old('longitude', $worksite->longitude)" />
                </div>

                <x-ui.input id="google_maps_link" label="Google Maps Link" name="google_maps_link" type="url" icon="external-link" :value="old('google_maps_link', $worksite->google_maps_link)" />
                <x-ui.textarea label="Additional Description" name="description" rows="2">{{ old('description', $worksite->description) }}</x-ui.textarea>

                <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_primary" value="1" @checked(old('is_primary', $worksite->is_primary)) class="rounded border-slate-300 text-brand-600">
                    <span>Set as primary worksite</span>
                </label>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.worksites.show', $worksite)" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Update Worksite</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
