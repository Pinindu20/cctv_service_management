<x-layouts.guest title="Forgot Password">
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-bold text-navy-950">Reset your password</h1>
            <p class="text-xs text-slate-500 mt-1">Enter your registered email address and we will send you a password reset link.</p>
        </div>

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf

            <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email')" required autofocus />

            <x-ui.button type="submit" variant="primary" size="lg" icon="send" class="w-full">
                Email Password Reset Link
            </x-ui.button>
        </form>

        <div class="pt-4 border-t border-slate-100 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:text-brand-700">Back to sign in</a>
        </div>
    </div>
</x-layouts.guest>
