<x-layouts.app title="Create Customer" subtitle="Register a new customer account with an auto-generated immutable customer code">
    @php
        $routePrefix = $routePrefix ?? 'admin';
        $currency = app(\App\Services\CompanyDetailService::class)->current()->currency_symbol ?: 'LKR';
    @endphp
    <div class="max-w-3xl">
        <x-ui.card title="Customer Account Details">
            <form method="POST" action="{{ route($routePrefix.'.customers.store') }}" class="space-y-4">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Full Name" name="name" icon="user" :value="old('name')" required />
                    <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email')" required />
                    <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone')" required />
                    <x-ui.select
                        label="Customer Type"
                        name="customer_type"
                        :options="['individual' => 'Individual', 'business' => 'Business']"
                        :selected="old('customer_type', 'individual')"
                        required
                    />
                    <x-ui.input label="Company Name (Optional)" name="company_name" icon="building-2" :value="old('company_name')" />
                    <x-ui.input label="Existing Outstanding Amount ({{ $currency }})" name="existing_outstanding_amount" type="number" step="0.01" min="0" icon="banknote" :value="old('existing_outstanding_amount', '0.00')" hint="Opening balance carried forward before system invoices." />
                    <x-ui.input label="Initial Password" name="password" type="password" icon="lock" required />
                    <x-ui.input label="Confirm Password" name="password_confirmation" type="password" icon="lock" required />
                </div>

                <x-ui.textarea label="Billing Address (Optional)" name="billing_address" rows="2">{{ old('billing_address') }}</x-ui.textarea>
                <x-ui.textarea label="Internal Notes (Optional)" name="notes" rows="2">{{ old('notes') }}</x-ui.textarea>

                <div class="flex flex-wrap gap-5 pt-1">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-brand-600">
                        <span>Account Active</span>
                    </label>
                </div>

                <div class="pt-3 flex items-center justify-end gap-2">
                    <x-ui.button :href="route($routePrefix.'.customers.index')" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Create Customer</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
