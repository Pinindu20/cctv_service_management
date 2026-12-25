<x-layouts.app title="Technician Portal" subtitle="Field technician qualification, approval status, and dispatch readiness">
    <x-slot:headerActions>
        <div class="flex flex-wrap items-center gap-2">
            @if ($technician?->isApproved())
                <x-ui.button :href="route('technician.billing.create')" variant="secondary" size="sm" icon="receipt">
                    New Invoice / Quote
                </x-ui.button>
            @endif
            <x-ui.button :href="route('technician.availability.index')" variant="primary" size="sm" icon="calendar-days">
                Manage Availability
            </x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        @if ($technician?->isPending())
            <x-ui.alert variant="warning" :dismissible="false" title="Pending Administrator Approval">
                Your technician application is currently under review. Only approved technicians can accept complaints or start maintenance jobs.
            </x-ui.alert>
        @elseif ($technician?->isRejected())
            <x-ui.alert variant="danger" :dismissible="false" title="Application Rejected">
                Your technician application was not approved. Reason: {{ $technician->rejection_reason ?? 'Contact administration for details.' }}
            </x-ui.alert>
        @elseif ($technician?->isApproved())
            <x-ui.alert variant="success" :dismissible="false" title="Approved for Field Operations">
                Your technician profile is verified and cleared to accept complaints and start maintenance jobs.
            </x-ui.alert>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <x-ui.stat-card label="Employee Code" :value="$technician?->employee_code ?? '—'" icon="id-card" tone="navy" />
            <x-ui.stat-card label="Approval Status" :value="$technician?->approval_status?->label() ?? 'Pending'" icon="shield-check" :tone="$technician?->isApproved() ? 'emerald' : 'amber'" />
            <x-ui.stat-card label="Position" :value="$technician?->position?->name ?? '—'" icon="hard-hat" tone="brand" />
        </div>

        <x-ui.card title="Technician Profile Summary">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-xs text-slate-500">NIC Number</p>
                    <p class="font-mono font-medium text-navy-900 mt-0.5">{{ $technician?->nic }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Base District / Town</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $technician?->district?->name }} / {{ $technician?->town?->name }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Trade Registration Number</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $technician?->registration_number ?: 'Not provided' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Address</p>
                    <p class="font-medium text-navy-900 mt-0.5">{{ $technician?->address }}</p>
                </div>
            </div>
        </x-ui.card>
    </div>
</x-layouts.app>
