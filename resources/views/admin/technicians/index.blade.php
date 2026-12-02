<x-layouts.app title="Technician Management" subtitle="Approve registrations, suspend/reactivate staff, and monitor technician performance">
    <x-slot:headerActions>
        <div class="flex items-center gap-2">
            <x-ui.button :href="route('admin.positions.index')" variant="outline" size="sm" icon="award">Positions</x-ui.button>
            <x-ui.button :href="route('admin.technicians.create')" variant="primary" size="sm" icon="user-plus">New Technician</x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6" x-data="{ rejectAction: '', rejectName: '' }">
        <x-ui.card>
            <form method="GET" action="{{ route('admin.technicians.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Code, NIC, name, phone..." />

                <x-ui.select
                    label="Approval"
                    name="approval_status"
                    :options="collect($approvalStatuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"
                    :selected="$approval"
                    placeholder="All"
                />

                <x-ui.select
                    label="Position"
                    name="position_id"
                    :options="$positions->pluck('name', 'id')->all()"
                    :selected="$positionId"
                    placeholder="All positions"
                />

                <x-ui.select
                    label="District / Area"
                    name="district_id"
                    :options="$districts->pluck('name', 'id')->all()"
                    :selected="$districtId"
                    placeholder="All districts"
                />

                <x-ui.select
                    label="Account"
                    name="account_status"
                    :options="['active' => 'Active', 'suspended' => 'Suspended']"
                    :selected="$accountStatus"
                    placeholder="All"
                />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route('admin.technicians.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($technicians->isEmpty())
            <x-ui.empty-state icon="hard-hat" title="No Technicians Found" description="Create a technician or adjust your search filters.">
                <x-ui.button :href="route('admin.technicians.create')" variant="primary" size="sm" icon="user-plus">Add Technician</x-ui.button>
            </x-ui.empty-state>
        @else
            <x-ui.table title="Technicians" subtitle="{{ $technicians->total() }} technicians">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">Technician</th>
                        <th class="px-5 py-3">Position &amp; Base</th>
                        <th class="px-5 py-3">Approval</th>
                        <th class="px-5 py-3">Duty / Tracking</th>
                        <th class="px-5 py-3">Account</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($technicians as $tech)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-3">
                                @if ($tech->user->avatar_path)
                                    <img src="{{ Storage::disk('public')->url($tech->user->avatar_path) }}" alt="{{ $tech->user->name }}" class="w-9 h-9 rounded-full object-cover border border-slate-200">
                                @else
                                    <div class="w-9 h-9 rounded-full bg-brand-50 text-brand-700 font-bold text-xs flex items-center justify-center border border-brand-200">
                                        {{ strtoupper(substr($tech->user->name, 0, 2)) }}
                                    </div>
                                @endif
                                <div>
                                    <a href="{{ route('admin.technicians.show', $tech) }}" class="font-semibold text-navy-900 hover:text-brand-600">{{ $tech->user->name }}</a>
                                    <p class="text-xs text-slate-500 font-mono">{{ $tech->employee_code }} · {{ $tech->nic }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-3.5 text-sm">
                            <p class="font-medium text-navy-900">{{ $tech->position?->name }}</p>
                            <p class="text-xs text-slate-500">{{ $tech->district?->name }} / {{ $tech->town?->name }} ({{ $tech->service_areas_count }} areas)</p>
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$tech->approval_status->badgeVariant()" dot>{{ $tech->approval_status->label() }}</x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$tech->duty_status->badgeVariant()" dot>{{ $tech->duty_status->label() }}</x-ui.badge>
                            @if ($tech->activeLocationSession)
                                <span class="block text-[11px] text-emerald-600 font-medium mt-1">Tracking Active</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$tech->user->is_active ? 'success' : 'danger'" dot>
                                {{ $tech->user->is_active ? 'Active' : 'Suspended' }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <x-ui.button :href="route('admin.technicians.show', $tech)" size="xs" variant="outline" icon="eye">View</x-ui.button>
                                <x-ui.button :href="route('admin.technicians.edit', $tech)" size="xs" variant="outline" icon="pencil">Edit</x-ui.button>

                                @if (! $tech->isApproved())
                                    <form method="POST" action="{{ route('admin.technicians.approve', $tech) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="primary" icon="check">Approve</x-ui.button>
                                    </form>
                                @endif

                                @if ($tech->isPending())
                                    <x-ui.button
                                        size="xs"
                                        variant="outline"
                                        icon="x"
                                        x-on:click="rejectAction = '{{ route('admin.technicians.reject', $tech) }}'; rejectName = '{{ addslashes($tech->user->name) }}'; $dispatch('open-modal', 'reject-tech-modal')"
                                    >
                                        Reject
                                    </x-ui.button>
                                @endif

                                @if ($tech->user->is_active)
                                    <form method="POST" action="{{ route('admin.technicians.suspend', $tech) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="danger" icon="ban">Suspend</x-ui.button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.technicians.reactivate', $tech) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="secondary" icon="rotate-ccw">Reactivate</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $technicians->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif

        <x-ui.modal name="reject-tech-modal" title="Reject Technician Registration" maxWidth="md">
            <form method="POST" :action="rejectAction" class="space-y-4">
                @csrf
                @method('PATCH')
                <p class="text-sm text-slate-600">Provide a rejection reason for <strong x-text="rejectName"></strong>.</p>
                <x-ui.textarea label="Reason" name="reason" rows="3" required />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'reject-tech-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="danger">Confirm Reject</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
