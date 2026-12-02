<x-layouts.guest title="Customer Registration">
    <div class="space-y-5">
        <div>
            <x-ui.badge variant="primary" dot>Customer Account</x-ui.badge>
            <h1 class="text-xl font-bold text-navy-950 mt-2">Create Customer Account</h1>
            <p class="text-xs text-slate-500 mt-1">Manage multiple worksites, submit CCTV &amp; network complaints, and track service visits.</p>
        </div>

        <form method="POST" action="{{ route('register.customer.store') }}" class="space-y-4">
            @csrf

            <x-ui.input
                label="Full Name"
                name="name"
                icon="user"
                :value="old('name')"
                placeholder="e.g., Kasun Perera"
                required
                autofocus
            />

            <x-ui.input
                label="Email Address"
                name="email"
                type="email"
                icon="mail"
                :value="old('email')"
                placeholder="kasun@company.lk"
                required
            />

            <x-ui.input
                label="Mobile Number"
                name="phone"
                type="tel"
                icon="phone"
                :value="old('phone')"
                placeholder="0771234567"
                required
            />

            <x-ui.input
                label="Password"
                name="password"
                type="password"
                icon="lock"
                placeholder="Minimum 8 characters with letters & numbers"
                required
            />

            <x-ui.input
                label="Confirm Password"
                name="password_confirmation"
                type="password"
                icon="lock"
                placeholder="Re-enter password"
                required
            />

            <x-ui.button type="submit" variant="primary" size="lg" icon="user-plus" class="w-full">
                Create Customer Account
            </x-ui.button>
        </form>

        <div class="pt-4 border-t border-slate-100 text-center text-xs text-slate-500">
            Already registered?
            <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Sign in</a>
        </div>
    </div>
</x-layouts.guest>
