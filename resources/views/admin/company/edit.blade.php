<x-layouts.app title="Company Details & Settings" subtitle="Shown on generated Service Reports, Quotations, and Invoices">
    <x-ui.card title="Company Branding & Contact Information" subtitle="Update once and all future PDF reports, quotations, and invoices will reflect these details">
        <form method="POST" action="{{ route('admin.company.update') }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.input label="Company Name" name="company_name" :value="old('company_name', $company->company_name)" required />
                <x-ui.input label="Tagline / Subtitle" name="tagline" :value="old('tagline', $company->tagline)" placeholder="e.g., CCTV Surveillance & Network Engineering Services" />
                <x-ui.input label="Address Line 1" name="address_line_1" :value="old('address_line_1', $company->address_line_1)" placeholder="No. 42, Galle Road" />
                <x-ui.input label="Address Line 2" name="address_line_2" :value="old('address_line_2', $company->address_line_2)" placeholder="Colombo 03" />
                <x-ui.input label="City" name="city" :value="old('city', $company->city)" placeholder="Colombo" />
                <x-ui.input label="Registration / Tax No." name="registration_number" :value="old('registration_number', $company->registration_number)" placeholder="PV-00000000" />
                <x-ui.input label="Phone Number" name="phone" :value="old('phone', $company->phone)" placeholder="+94 11 234 5678" />
                <x-ui.input label="Email Address" name="email" type="email" :value="old('email', $company->email)" placeholder="info@company.lk" />
                <x-ui.input label="Website" name="website" :value="old('website', $company->website)" placeholder="https://company.lk" />
                <x-ui.input label="Currency Code / Symbol" name="currency_symbol" :value="old('currency_symbol', $company->currency_symbol ?: 'LKR')" placeholder="LKR" required />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-slate-100">
                <x-ui.textarea label="Quotation Terms & Notes" name="quotation_terms" rows="4" placeholder="Validity, pricing, and approval terms...">{{ old('quotation_terms', $company->quotation_terms) }}</x-ui.textarea>
                <x-ui.textarea label="Invoice Terms & Payment Notes" name="invoice_terms" rows="4" placeholder="Payment terms, bank details, and warranty notes...">{{ old('invoice_terms', $company->invoice_terms) }}</x-ui.textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 space-y-3">
                <label class="block text-sm font-medium text-navy-900">Company Logo (Optional)</label>
                @if ($company->logo_path)
                    <div class="flex items-center gap-4">
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk(config('service_management.storage.public_disk', 'public'))->url($company->logo_path) }}" alt="{{ $company->company_name }}" class="h-14 w-auto rounded-lg border border-slate-200 bg-white p-1.5 object-contain">
                        <label class="inline-flex items-center gap-2 text-xs text-rose-600 cursor-pointer">
                            <input type="checkbox" name="remove_logo" value="1" class="rounded border-slate-300 text-rose-600">
                            <span>Remove current logo</span>
                        </label>
                    </div>
                @endif
                <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp" class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                <p class="text-[11px] text-slate-500">PNG, JPG, or WebP up to 2 MB. Displayed in PDF report, quotation, and invoice headers.</p>
                @error('logo')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div class="pt-3 flex justify-end">
                <x-ui.button type="submit" variant="primary" icon="save">Save Company Details</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</x-layouts.app>
