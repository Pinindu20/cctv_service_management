<x-layouts.app title="My Worksites" subtitle="Manage worksite locations, map coordinates, and on-site contacts">
    <x-slot:headerActions>
        <x-ui.button :href="route('customer.worksites.create')" variant="primary" size="sm" icon="plus">
            Add Worksite
        </x-ui.button>
    </x-slot:headerActions>

    @if ($worksites->isEmpty())
        <x-ui.empty-state
            icon="building-2"
            title="No Worksites Configured"
            description="Create one or more worksites for your branches, warehouses, or residences."
        >
            <x-ui.button :href="route('customer.worksites.create')" variant="primary" icon="plus">Add Worksite</x-ui.button>
        </x-ui.empty-state>
    @else
        <x-ui.table title="Worksite Directory" subtitle="{{ $worksites->total() }} locations">
            <x-slot:head>
                <tr>
                    <th class="px-5 py-3">Site</th>
                    <th class="px-5 py-3">District / Town</th>
                    <th class="px-5 py-3">Address &amp; Phone</th>
                    <th class="px-5 py-3">Contacts</th>
                    <th class="px-5 py-3">Type</th>
                    <th class="px-5 py-3 text-right">Actions</th>
                </tr>
            </x-slot:head>

            @foreach ($worksites as $worksite)
                <tr class="hover:bg-slate-50/80">
                    <td class="px-5 py-3.5">
                        <a href="{{ route('customer.worksites.show', $worksite) }}" class="font-semibold text-navy-900 hover:text-brand-600">{{ $worksite->site_name }}</a>
                        <p class="font-mono text-xs text-slate-500">{{ $worksite->site_code }}</p>
                    </td>
                    <td class="px-5 py-3.5 text-sm">{{ $worksite->district?->name }} / {{ $worksite->town?->name }}</td>
                    <td class="px-5 py-3.5 text-sm text-slate-600">
                        {{ $worksite->address_line_1 }}
                        @if ($worksite->contact_number)
                            <span class="block text-xs text-slate-400">{{ $worksite->contact_number }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-3.5 text-sm">{{ $worksite->contacts_count }}</td>
                    <td class="px-5 py-3.5">
                        <x-ui.badge :variant="$worksite->is_primary ? 'primary' : 'neutral'">
                            {{ $worksite->is_primary ? 'Primary' : 'Branch' }}
                        </x-ui.badge>
                    </td>
                    <td class="px-5 py-3.5 text-right">
                        <div class="inline-flex items-center gap-1.5">
                            <x-ui.button :href="route('customer.worksites.show', $worksite)" size="xs" variant="outline" icon="users">Contacts</x-ui.button>
                            <x-ui.button :href="route('customer.worksites.edit', $worksite)" size="xs" variant="outline" icon="pencil">Edit</x-ui.button>
                            <form method="POST" action="{{ route('customer.worksites.destroy', $worksite) }}" onsubmit="return confirm('Remove this worksite?')">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Remove</x-ui.button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach

            <x-slot:pagination>
                {{ $worksites->links() }}
            </x-slot:pagination>
        </x-ui.table>
    @endif
</x-layouts.app>
