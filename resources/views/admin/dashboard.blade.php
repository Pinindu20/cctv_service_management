<x-layouts.app title="Admin Dashboard" subtitle="Real-time operational overview across customers, technicians, complaints, and field visits">
    <x-slot:headerActions>
        <x-ui.button :href="route('admin.users.index')" variant="primary" size="sm" icon="users">
            Users &amp; Approvals
        </x-ui.button>
    </x-slot:headerActions>

    <livewire:admin.dashboard-overview />
</x-layouts.app>
