<x-layouts.app title="{{ $worksite->site_name }} ({{ $worksite->site_code }})" subtitle="Worksite overview and contact persons">
    <x-slot:headerActions>
        <div class="flex items-center gap-2">
            <x-ui.button :href="route('admin.worksites.edit', $worksite)" variant="outline" size="sm" icon="pencil">Edit Worksite</x-ui.button>
            <x-ui.button :href="route('admin.customers.show', $worksite->customer)" variant="navy" size="sm" icon="user">Customer Profile</x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        <x-ui.card title="Worksite Information">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-xs text-slate-500">Customer</p>
                    <p class="font-semibold text-navy-900 mt-0.5">{{ $worksite->customer->user->name }} ({{ $worksite->customer->customer_code }})</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">District / Town</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $worksite->district?->name }} / {{ $worksite->town?->name }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Contact Number</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $worksite->contact_number ?: '—' }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs text-slate-500">Full Address</p>
                    <p class="text-slate-700 mt-0.5">{{ $worksite->address_line_1 }} @if($worksite->address_line_2) ({{ $worksite->address_line_2 }}) @endif</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Coordinates / Map</p>
                    <p class="font-mono text-xs text-slate-700 mt-0.5">
                        {{ $worksite->latitude && $worksite->longitude ? $worksite->latitude.', '.$worksite->longitude : 'Not set' }}
                    </p>
                    @if ($worksite->google_maps_link)
                        <a href="{{ $worksite->google_maps_link }}" target="_blank" class="inline-flex items-center gap-1 text-xs text-brand-600 hover:underline mt-1">
                            Open Google Maps <x-ui.icon name="external-link" class="w-3 h-3" />
                        </a>
                    @endif
                </div>
                @if ($worksite->description)
                    <div class="sm:col-span-3">
                        <p class="text-xs text-slate-500">Additional Description</p>
                        <p class="text-slate-700 mt-0.5">{{ $worksite->description }}</p>
                    </div>
                @endif
            </div>
        </x-ui.card>

        {{-- Worksite Contacts --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <x-ui.card title="Worksite Contact Persons" subtitle="Multiple authorized on-site contacts">
                    @if ($worksite->contacts->isEmpty())
                        <x-ui.empty-state icon="users" title="No Contacts Added" description="Add on-site contact persons for technician coordination." />
                    @else
                        <x-ui.table>
                            <x-slot:head>
                                <tr>
                                    <th class="px-4 py-3">Name</th>
                                    <th class="px-4 py-3">Phone</th>
                                    <th class="px-4 py-3">Primary</th>
                                    <th class="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </x-slot:head>
                            @foreach ($worksite->contacts as $contact)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-navy-900">{{ $contact->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $contact->designation ?: 'Site Contact' }} @if($contact->email) · {{ $contact->email }} @endif</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm">{{ $contact->phone }}</td>
                                    <td class="px-4 py-3">
                                        <x-ui.badge :variant="$contact->is_primary ? 'primary' : 'neutral'">
                                            {{ $contact->is_primary ? 'Primary' : 'Secondary' }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('admin.contacts.destroy', $contact) }}" onsubmit="return confirm('Remove contact person?')">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Remove</x-ui.button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </x-ui.table>
                    @endif
                </x-ui.card>
            </div>

            <x-ui.card title="Add Contact Person">
                <form method="POST" action="{{ route('admin.worksites.contacts.store', $worksite) }}" class="space-y-3.5">
                    @csrf
                    <x-ui.input label="Contact Name" name="name" required />
                    <x-ui.input label="Designation (Optional)" name="designation" placeholder="e.g., Security Officer" />
                    <x-ui.input label="Phone" name="phone" type="tel" required />
                    <x-ui.input label="Alternate Phone (Optional)" name="alternate_phone" type="tel" />
                    <x-ui.input label="Email (Optional)" name="email" type="email" />
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_primary" value="1" class="rounded border-slate-300 text-brand-600">
                        <span>Primary contact</span>
                    </label>
                    <x-ui.button type="submit" variant="primary" icon="user-plus" class="w-full">Add Contact</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Installed Equipment & Assets --}}
        <x-ui.card title="Installed Equipment &amp; Assets ({{ $worksite->assets->count() }})" subtitle="CCTV cameras, NVRs, switches, and network devices at this site">
            <x-slot:actions>
                <x-ui.button :href="route('admin.assets.create', ['worksite_id' => $worksite->id])" size="xs" variant="primary" icon="plus">
                    Register Equipment
                </x-ui.button>
            </x-slot:actions>

            @if ($worksite->assets->isEmpty())
                <x-ui.empty-state icon="cctv" title="No Equipment Registered" description="Register cameras, NVRs, switches, or power devices installed at this worksite." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3">Asset Tag</th>
                            <th class="px-4 py-3">Equipment</th>
                            <th class="px-4 py-3">Location / Serial</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($worksite->assets as $asset)
                        @php $assetStatus = $asset->statusEnum(); @endphp
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-brand-700">
                                <a href="{{ route('admin.assets.show', $asset) }}" class="hover:underline">{{ $asset->asset_tag }}</a>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-navy-900">{{ $asset->assetTypeLabel() }}</p>
                                <p class="text-xs text-slate-500">{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: 'Generic' }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $asset->location_label ?: '—' }}
                                @if ($asset->serial_number)
                                    <span class="block font-mono text-[11px] text-slate-400">SN: {{ $asset->serial_number }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$assetStatus->badgeVariant()" dot>{{ $assetStatus->label() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <x-ui.button :href="route('admin.assets.show', $asset)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    </div>
</x-layouts.app>
