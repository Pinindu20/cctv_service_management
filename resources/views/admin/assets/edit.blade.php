<x-layouts.app title="Edit Asset {{ $asset->asset_tag }}" subtitle="Update hardware metadata, worksite assignment, warranty, and technical specs">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.assets.show', $asset)" variant="outline" size="sm" icon="arrow-left">
            Back to Asset
        </x-ui.button>
    </x-slot:headerActions>

    <div class="max-w-4xl">
        <x-ui.card title="Edit {{ $asset->asset_tag }}">
            <form method="POST" action="{{ route('admin.assets.update', $asset) }}" class="space-y-5">
                @csrf
                @method('PUT')

                @php $specs = $asset->specifications ?? []; @endphp

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.select
                        label="Worksite"
                        name="worksite_id"
                        :options="$worksites->mapWithKeys(fn ($w) => [$w->id => $w->site_name.' — '.$w->customer?->user?->name.' ('.$w->customer?->customer_code.')'])->all()"
                        :selected="old('worksite_id', $asset->worksite_id)"
                        required
                    />

                    <x-ui.input
                        label="Asset Tag"
                        name="asset_tag"
                        icon="tag"
                        :value="old('asset_tag', $asset->asset_tag)"
                        required
                    />

                    <x-ui.select
                        label="Equipment Type"
                        name="asset_type"
                        :options="$assetTypes"
                        :selected="old('asset_type', $asset->asset_type)"
                        required
                    />

                    <x-ui.select
                        label="Operational Status"
                        name="status"
                        :options="$statuses"
                        :selected="old('status', $asset->status)"
                        required
                    />

                    <x-ui.input label="Brand / Manufacturer" name="brand" :value="old('brand', $asset->brand)" />
                    <x-ui.input label="Model" name="model" :value="old('model', $asset->model)" />
                    <x-ui.input label="Serial Number" name="serial_number" :value="old('serial_number', $asset->serial_number)" />
                    <x-ui.input label="Mounted / Installed Location" name="location_label" :value="old('location_label', $asset->location_label)" />

                    <x-ui.input label="Installation Date" name="installed_at" type="date" :value="old('installed_at', $asset->installed_at?->toDateString())" />
                    <x-ui.input label="Warranty Expiry Date" name="warranty_expires_at" type="date" :value="old('warranty_expires_at', $asset->warranty_expires_at?->toDateString())" />
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Technical Specifications (Optional)</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <x-ui.input label="IP Address" name="specifications[ip_address]" :value="old('specifications.ip_address', $specs['ip_address'] ?? '')" />
                        <x-ui.input label="MAC Address" name="specifications[mac_address]" :value="old('specifications.mac_address', $specs['mac_address'] ?? '')" />
                        <x-ui.input label="Channels / Capacity" name="specifications[capacity_or_channels]" :value="old('specifications.capacity_or_channels', $specs['capacity_or_channels'] ?? '')" />
                        <x-ui.input label="Firmware Version" name="specifications[firmware_version]" :value="old('specifications.firmware_version', $specs['firmware_version'] ?? '')" />
                    </div>
                </div>

                <x-ui.textarea label="Technical Notes" name="notes" rows="3">{{ old('notes', $asset->notes) }}</x-ui.textarea>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.assets.show', $asset)" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
