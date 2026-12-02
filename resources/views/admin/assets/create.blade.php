<x-layouts.app title="Register Equipment / Asset" subtitle="Assign CCTV or network hardware to a customer worksite">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.assets.index')" variant="outline" size="sm" icon="arrow-left">
            Back to Assets
        </x-ui.button>
    </x-slot:headerActions>

    <div class="max-w-4xl">
        <x-ui.card title="Asset Registration Details">
            <form method="POST" action="{{ route('admin.assets.store') }}" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.select
                        label="Worksite"
                        name="worksite_id"
                        :options="$worksites->mapWithKeys(fn ($w) => [$w->id => $w->site_name.' — '.$w->customer?->user?->name.' ('.$w->customer?->customer_code.')'])->all()"
                        :selected="old('worksite_id', $selectedWorksiteId)"
                        placeholder="Select customer worksite..."
                        required
                    />

                    <x-ui.input
                        label="Asset Tag (Optional)"
                        name="asset_tag"
                        icon="tag"
                        :value="old('asset_tag')"
                        placeholder="Leave blank to auto-generate (e.g. AST-000001)"
                    />

                    <x-ui.select
                        label="Equipment Type"
                        name="asset_type"
                        :options="$assetTypes"
                        :selected="old('asset_type', 'ip_camera')"
                        placeholder="Select equipment type..."
                        required
                    />

                    <x-ui.select
                        label="Operational Status"
                        name="status"
                        :options="$statuses"
                        :selected="old('status', 'active')"
                        required
                    />

                    <x-ui.input label="Brand / Manufacturer" name="brand" :value="old('brand')" placeholder="e.g. Hikvision, Dahua, Ubiquiti" />
                    <x-ui.input label="Model" name="model" :value="old('model')" placeholder="e.g. DS-2CD2143G2-I" />
                    <x-ui.input label="Serial Number" name="serial_number" :value="old('serial_number')" placeholder="Device S/N" />
                    <x-ui.input label="Mounted / Installed Location" name="location_label" :value="old('location_label')" placeholder="e.g. Main Gate Pole #1, Server Rack" />

                    <x-ui.input label="Installation Date" name="installed_at" type="date" :value="old('installed_at')" />
                    <x-ui.input label="Warranty Expiry Date" name="warranty_expires_at" type="date" :value="old('warranty_expires_at')" />
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-3">Technical Specifications (Optional)</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <x-ui.input label="IP Address" name="specifications[ip_address]" :value="old('specifications.ip_address')" placeholder="192.168.1.64" />
                        <x-ui.input label="MAC Address" name="specifications[mac_address]" :value="old('specifications.mac_address')" placeholder="AA:BB:CC:DD:EE:FF" />
                        <x-ui.input label="Channels / Capacity" name="specifications[capacity_or_channels]" :value="old('specifications.capacity_or_channels')" placeholder="e.g. 4MP / 16-ch / 8TB" />
                        <x-ui.input label="Firmware Version" name="specifications[firmware_version]" :value="old('specifications.firmware_version')" placeholder="e.g. V5.7.15" />
                    </div>
                </div>

                <x-ui.textarea label="Technical Notes (Optional)" name="notes" rows="3" placeholder="Mounting height, PoE port number, cable run, or maintenance caveats...">{{ old('notes') }}</x-ui.textarea>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <x-ui.button :href="route('admin.assets.index')" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Register Asset</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
