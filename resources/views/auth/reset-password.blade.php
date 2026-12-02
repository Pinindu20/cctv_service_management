<x-layouts.guest title="Choose New Password">
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-bold text-navy-950">Set a new password</h1>
            <p class="text-xs text-slate-500 mt-1">Choose a strong password containing letters and numbers.</p>
        </div>

        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email', $email)" required />
            <x-ui.input label="New Password" name="password" type="password" icon="lock" required autofocus />
            <x-ui.input label="Confirm New Password" name="password_confirmation" type="password" icon="lock" required />

            <x-ui.button type="submit" variant="primary" size="lg" icon="check" class="w-full">
                Reset Password
            </x-ui.button>
        </form>
    </div>
</x-layouts.guest>
