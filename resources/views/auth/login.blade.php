<x-layouts.guest title="Sign In">
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-bold text-navy-950">Welcome back</h1>
            <p class="text-xs text-slate-500 mt-1">Sign in using your email address or mobile number.</p>
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
            @csrf

            <x-ui.input
                label="Email or Mobile Number"
                name="identifier"
                type="text"
                icon="user"
                :value="old('identifier')"
                placeholder="name@company.com or 0771234567"
                required
                autofocus
            />

            <x-ui.input
                label="Password"
                name="password"
                type="password"
                icon="lock"
                placeholder="Enter your password"
                required
            />

            <div class="flex items-center justify-between text-xs">
                <label class="inline-flex items-center gap-2 text-slate-600 cursor-pointer">
                    <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                    <span>Remember me</span>
                </label>

                <a href="{{ route('password.request') }}" class="font-medium text-brand-600 hover:text-brand-700">
                    Forgot password?
                </a>
            </div>

            <x-ui.button type="submit" variant="primary" size="lg" icon="log-in" class="w-full">
                Sign In
            </x-ui.button>
        </form>

        <div class="pt-4 border-t border-slate-100 text-center space-y-2">
            <p class="text-xs text-slate-500">New to the service portal?</p>
            <div class="flex items-center justify-center gap-3 text-xs font-semibold">
                <a href="{{ route('register.customer') }}" class="text-brand-600 hover:text-brand-700">Register as Customer</a>
                <span class="text-slate-300">|</span>
                <a href="{{ route('register.technician') }}" class="text-navy-800 hover:text-navy-950">Apply as Technician</a>
            </div>
        </div>
    </div>
</x-layouts.guest>
