<x-layouts.guest title="Service Operations Platform">
    <div class="space-y-6">
        <div class="space-y-2">
            <x-ui.badge variant="primary" dot>Service Operations Portal</x-ui.badge>
            <h1 class="text-xl font-bold text-navy-950">CCTV &amp; Network Service Management</h1>
            <p class="text-sm text-slate-600 leading-relaxed">
                Centralized complaint intake, appointment scheduling, preventive maintenance, and live field technician dispatch.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-2.5">
            @auth
                <x-ui.button :href="route(auth()->user()->dashboardRouteName())" variant="primary" size="lg" icon="layout-dashboard" class="w-full">
                    Go to My Dashboard
                </x-ui.button>
            @else
                <x-ui.button :href="route('login')" variant="primary" size="lg" icon="log-in" class="w-full">
                    Sign In to Your Account
                </x-ui.button>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                    <x-ui.button :href="route('register.customer')" variant="secondary" size="md" icon="building-2" class="w-full">
                        Customer Sign Up
                    </x-ui.button>
                    <x-ui.button :href="route('register.technician')" variant="outline" size="md" icon="hard-hat" class="w-full">
                        Technician Sign Up
                    </x-ui.button>
                </div>
            @endauth
        </div>

        <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Timezone: <strong class="text-navy-900">{{ config('app.timezone') }}</strong></span>
            <a href="{{ route('api.v1.health') }}" target="_blank" class="text-brand-600 hover:underline font-medium">API v1 Health</a>
        </div>
    </div>
</x-layouts.guest>
