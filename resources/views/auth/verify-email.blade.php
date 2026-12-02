<x-layouts.guest title="Verify Email Address">
    <div class="space-y-5">
        <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center">
            <x-ui.icon name="mail-check" class="w-6 h-6" />
        </div>

        <div>
            <h1 class="text-xl font-bold text-navy-950">Verify your email address</h1>
            <p class="text-sm text-slate-600 mt-1.5 leading-relaxed">
                We sent a verification link to <strong class="text-navy-900">{{ auth()->user()->email }}</strong>. Please click the link to activate full portal access.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row items-center gap-3">
            <form method="POST" action="{{ route('verification.send') }}" class="w-full sm:w-auto flex-1">
                @csrf
                <x-ui.button type="submit" variant="primary" size="md" icon="send" class="w-full">
                    Resend Verification Email
                </x-ui.button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="w-full sm:w-auto">
                @csrf
                <x-ui.button type="submit" variant="outline" size="md" icon="log-out" class="w-full">
                    Sign Out
                </x-ui.button>
            </form>
        </div>
    </div>
</x-layouts.guest>
