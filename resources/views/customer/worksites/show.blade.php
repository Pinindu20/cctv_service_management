<x-layouts.app title="{{ $worksite->site_name }} ({{ $worksite->site_code }})" subtitle="Worksite location details and authorized contact persons">
    <x-slot:headerActions>
        <div class="flex items-center gap-2">
            <x-ui.button :href="route('customer.worksites.edit', $worksite)" variant="outline" size="sm" icon="pencil">Edit Worksite</x-ui.button>
            <x-ui.button :href="route('customer.worksites.index')" variant="navy" size="sm" icon="arrow-left">All Worksites</x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        <x-ui.card title="Worksite Details">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div>
                    <p class="text-xs text-slate-500">District / Town</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $worksite->district?->name }} / {{ $worksite->town?->name }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Contact Number</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $worksite->contact_number ?: '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Coordinates</p>
                    <p class="font-mono text-xs text-slate-700 mt-0.5">
                        {{ $worksite->latitude && $worksite->longitude ? $worksite->latitude.', '.$worksite->longitude : 'Not pinned' }}
                    </p>
                    @if ($worksite->google_maps_link)
                        <a href="{{ $worksite->google_maps_link }}" target="_blank" class="inline-flex items-center gap-1 text-xs text-brand-600 hover:underline mt-1">
                            View on Google Maps <x-ui.icon name="external-link" class="w-3 h-3" />
                        </a>
                    @endif
                </div>
                <div class="sm:col-span-3">
                    <p class="text-xs text-slate-500">Full Address</p>
                    <p class="text-slate-700 mt-0.5">{{ $worksite->address_line_1 }}</p>
                </div>
                @if ($worksite->description)
                    <div class="sm:col-span-3">
                        <p class="text-xs text-slate-500">Additional Description</p>
                        <p class="text-slate-700 mt-0.5">{{ $worksite->description }}</p>
                    </div>
                @endif
            </div>
        </x-ui.card>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <x-ui.card title="Contact Persons ({{ $worksite->contacts->count() }})" subtitle="Add multiple site contacts so technicians know who to meet on arrival">
                    @if ($worksite->contacts->isEmpty())
                        <x-ui.empty-state icon="users" title="No Contact Persons Yet" description="Add at least one contact person for this worksite using the form on the right." />
                    @else
                        <x-ui.table>
                            <x-slot:head>
                                <tr>
                                    <th class="px-4 py-3">Name</th>
                                    <th class="px-4 py-3">Phone</th>
                                    <th class="px-4 py-3">Role</th>
                                    <th class="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </x-slot:head>
                            @foreach ($worksite->contacts as $contact)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-navy-900">{{ $contact->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $contact->designation ?: 'Contact' }} @if($contact->email) · {{ $contact->email }} @endif</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm">{{ $contact->phone }}</td>
                                    <td class="px-4 py-3">
                                        <x-ui.badge :variant="$contact->is_primary ? 'primary' : 'neutral'">{{ $contact->is_primary ? 'Primary' : 'Secondary' }}</x-ui.badge>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST" action="{{ route('customer.contacts.destroy', $contact) }}" onsubmit="return confirm('Remove this contact?')">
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
                <form method="POST" action="{{ route('customer.worksites.contacts.store', $worksite) }}" class="space-y-3.5">
                    @csrf
                    <x-ui.input label="Contact Name" name="name" required />
                    <x-ui.input label="Designation (Optional)" name="designation" placeholder="e.g., Branch Manager" />
                    <x-ui.input label="Phone" name="phone" type="tel" required />
                    <x-ui.input label="Alternate Phone (Optional)" name="alternate_phone" type="tel" />
                    <x-ui.input label="Email (Optional)" name="email" type="email" />
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_primary" value="1" class="rounded border-slate-300 text-brand-600">
                        <span>Set as primary contact</span>
                    </label>
                    <x-ui.button type="submit" variant="primary" icon="user-plus" class="w-full">Add Contact</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
