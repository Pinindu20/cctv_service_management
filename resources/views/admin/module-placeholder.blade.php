<x-layouts.app :title="$module['title']" :subtitle="$module['phase']">
    <x-ui.card>
        <x-ui.empty-state
            :icon="$module['icon']"
            :title="$module['title']"
            :description="$module['description']"
        >
            <x-ui.button :href="route('admin.dashboard')" variant="primary" icon="arrow-left">
                Return to Admin Dashboard
            </x-ui.button>
        </x-ui.empty-state>
    </x-ui.card>
</x-layouts.app>
