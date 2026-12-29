<x-layouts.app title="Edit Customer {{ $customer->customer_code }}" subtitle="Update customer account and billing details">
    @php
        $routePrefix = $routePrefix ?? 'admin';
        $currency = app(\App\Services\CompanyDetailService::class)->current()->currency_symbol ?: 'LKR';
        $existingPaid = round((float) ($customer->existing_outstanding_paid ?? 0), 2);
        $existingHint = $existingPaid > 0
            ? 'Already paid: '.$currency.' '.number_format($existingPaid, 2).'. Cannot set below paid amount.'
            : 'Opening balance carried forward before system invoices.';
    @endphp
    <div class="max-w-3xl">
        <x-ui.card title="Customer Profile">
            <form method="POST" action="{{ route($routePrefix.'.customers.update', $customer) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.input label="Customer Code (Immutable)" name="_customer_code" :value="$customer->customer_code" disabled hint="Generated automatically and locked permanently." />
                    <x-ui.select
                        label="Customer Type"
                        name="customer_type"
                        :options="['individual' => 'Individual', 'business' => 'Business']"
                        :selected="old('customer_type', $customer->customer_type?->value)"
                        required
                    />
                    <x-ui.input label="Full Name" name="name" icon="user" :value="old('name', $customer->user->name)" required />
                    <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email', $customer->user->email)" required />
                    <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone', $customer->user->phone)" required />
                    <x-ui.input label="Company Name (Optional)" name="company_name" icon="building-2" :value="old('company_name', $customer->company_name)" />
                    <x-ui.input
                        label="Existing Outstanding Amount ({{ $currency }})"
                        name="existing_outstanding_amount"
                        type="number"
                        step="0.01"
                        :min="number_format($existingPaid, 2, '.', '')"
                        icon="banknote"
                        :value="old('existing_outstanding_amount', number_format((float) ($customer->existing_outstanding_amount ?? 0), 2, '.', ''))"
                        :hint="$existingHint"
                    />
                </div>

                <x-ui.textarea label="Billing Address (Optional)" name="billing_address" rows="2">{{ old('billing_address', $customer->billing_address) }}</x-ui.textarea>
                <x-ui.textarea label="Internal Notes (Optional)" name="notes" rows="2">{{ old('notes', $customer->notes) }}</x-ui.textarea>

                <div class="pt-3 flex items-center justify-end gap-2">
                    <x-ui.button :href="route($routePrefix.'.customers.show', $customer)" variant="outline">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
