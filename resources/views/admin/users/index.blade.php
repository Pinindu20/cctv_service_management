<x-layouts.app title="Users & Technician Approvals" subtitle="Manage account activation and approve or reject technician registrations">
    <div class="space-y-6" x-data="{ rejectAction: '', rejectName: '' }">
        <x-ui.card>
            <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <x-ui.input label="Search" name="search" icon="search" :value="$search" placeholder="Name, email, phone..." />

                <x-ui.select
                    label="Role"
                    name="role"
                    :options="['admin' => 'Admin', 'customer' => 'Customer', 'technician' => 'Technician']"
                    :selected="$roleFilter"
                    placeholder="All roles"
                />

                <x-ui.select
                    label="Account Status"
                    name="status"
                    :options="['active' => 'Active', 'inactive' => 'Deactivated']"
                    :selected="$statusFilter"
                    placeholder="All statuses"
                />

                <x-ui.select
                    label="Tech Approval"
                    name="approval"
                    :options="['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected']"
                    :selected="$approvalFilter"
                    placeholder="Any"
                />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route('admin.users.index')" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        @if ($users->isEmpty())
            <x-ui.empty-state icon="users" title="No Accounts Found" description="Try adjusting your search or filter criteria." />
        @else
            <x-ui.table title="Registered Accounts" subtitle="{{ $users->total() }} total users">
                <x-slot:head>
                    <tr>
                        <th class="px-5 py-3">User</th>
                        <th class="px-5 py-3">Role / Code</th>
                        <th class="px-5 py-3">Verification</th>
                        <th class="px-5 py-3">Account</th>
                        <th class="px-5 py-3">Technician Status</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($users as $account)
                    <tr class="hover:bg-slate-50/80">
                        <td class="px-5 py-3.5">
                            <p class="font-semibold text-navy-900">{{ $account->name }}</p>
                            <p class="text-xs text-slate-500">{{ $account->email }} @if($account->phone) · {{ $account->phone }} @endif</p>
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge variant="navy">{{ $account->roleEnum()?->label() }}</x-ui.badge>
                            @if ($account->customerProfile)
                                <span class="block mt-1 font-mono text-[11px] text-slate-500">{{ $account->customerProfile->customer_code }}</span>
                            @elseif ($account->technicianProfile)
                                <span class="block mt-1 font-mono text-[11px] text-slate-500">{{ $account->technicianProfile->employee_code }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$account->hasVerifiedEmail() ? 'success' : 'warning'">
                                {{ $account->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5">
                            <x-ui.badge :variant="$account->is_active ? 'success' : 'danger'" dot>
                                {{ $account->is_active ? 'Active' : 'Deactivated' }}
                            </x-ui.badge>
                        </td>
                        <td class="px-5 py-3.5">
                            @if ($tech = $account->technicianProfile)
                                <x-ui.badge :variant="$tech->approval_status->badgeVariant()" dot>
                                    {{ $tech->approval_status->label() }}
                                </x-ui.badge>
                                <span class="block mt-1 text-[11px] text-slate-500">{{ $tech->position?->name }}</span>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                @if ($tech && ! $tech->isApproved())
                                    <form method="POST" action="{{ route('admin.technicians.approve', $tech) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="primary" icon="check">Approve</x-ui.button>
                                    </form>
                                @endif

                                @if ($tech && $tech->isPending())
                                    <x-ui.button
                                        size="xs"
                                        variant="outline"
                                        icon="x"
                                        x-on:click="rejectAction = '{{ route('admin.technicians.reject', $tech) }}'; rejectName = '{{ addslashes($account->name) }}'; $dispatch('open-modal', 'reject-technician-modal')"
                                    >
                                        Reject
                                    </x-ui.button>
                                @endif

                                @if ($account->id !== auth()->id())
                                    @if ($account->is_active)
                                        <form method="POST" action="{{ route('admin.users.deactivate', $account) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="xs" variant="danger" icon="user-x">Deactivate</x-ui.button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.activate', $account) }}">
                                            @csrf
                                            @method('PATCH')
                                            <x-ui.button type="submit" size="xs" variant="secondary" icon="user-check">Activate</x-ui.button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $users->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif

        {{-- Reject Technician Modal --}}
        <x-ui.modal name="reject-technician-modal" title="Reject Technician Application" maxWidth="md">
            <form method="POST" :action="rejectAction" class="space-y-4">
                @csrf
                @method('PATCH')

                <p class="text-sm text-slate-600">
                    Provide a rejection reason for <strong class="text-navy-900" x-text="rejectName"></strong>.
                </p>

                <x-ui.textarea label="Rejection Reason" name="reason" rows="3" placeholder="e.g., Invalid NIC details or incomplete credentials." required />

                <div class="flex items-center justify-end gap-2 pt-2">
                    <x-ui.button variant="outline" x-on:click="$dispatch('close-modal', 'reject-technician-modal')">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="danger" icon="x-circle">Confirm Rejection</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </div>
</x-layouts.app>
