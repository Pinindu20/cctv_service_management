@php
    $isCreateBankForm = old('_bank_form') === 'create';
    $isEditBankForm = old('_bank_form') === 'edit';
    $branchOptions = $branches->map(fn ($branch) => [
        'id' => $branch->id,
        'bank_id' => $branch->bank_id,
        'name' => $branch->name,
        'code' => $branch->code,
    ])->values();
    $savedBankDetailsMap = $bankDetails->mapWithKeys(fn ($detail) => [
        $detail->id => [
            'id' => $detail->id,
            'update_url' => route('admin.company.bank-details.update', $detail),
            'bank_id' => (string) $detail->bank_id,
            'branch_id' => (string) $detail->branch_id,
            'account_number' => (string) $detail->account_number,
            'account_holder_name' => (string) $detail->account_holder_name,
            'is_default' => (bool) $detail->is_default,
        ],
    ])->all();
@endphp

<x-layouts.app title="Company Details & Settings" subtitle="Shown on generated Service Reports, Quotations, and Invoices">
    <div class="space-y-6">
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
                            <img src="{{ app(\App\Services\CompanyDetailService::class)->logoUrl($company) }}" alt="{{ $company->company_name }}" class="h-14 w-auto rounded-lg border border-slate-200 bg-white p-1.5 object-contain">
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

        <div
            class="space-y-6"
            x-data="{
                branches: @js($branchOptions),
                savedDetails: @js($savedBankDetailsMap),
                addBankId: @js($isCreateBankForm ? (string) old('bank_id', '') : ''),
                addBranchId: @js($isCreateBankForm ? (string) old('branch_id', '') : ''),
                editId: '',
                editAction: '',
                editBankId: '',
                editBranchId: '',
                editAccountNumber: '',
                editAccountHolderName: '',
                editIsDefault: false,
                get addBranches() {
                    if (!this.addBankId) return [];
                    return this.branches.filter(b => String(b.bank_id) === String(this.addBankId));
                },
                get editBranches() {
                    if (!this.editBankId) return [];
                    return this.branches.filter(b => String(b.bank_id) === String(this.editBankId));
                },
                init() {
                    if (this.addBranchId) {
                        const savedBranchId = String(this.addBranchId);
                        this.addBranchId = '';
                        this.$nextTick(() => {
                            this.addBranchId = savedBranchId;
                        });
                    }
                },
                openEditModal(detail) {
                    if (!detail) return;
                    this.editId = String(detail.id);
                    this.editAction = detail.update_url;
                    this.editBankId = String(detail.bank_id);
                    this.editAccountNumber = detail.account_number;
                    this.editAccountHolderName = detail.account_holder_name;
                    this.editIsDefault = Boolean(detail.is_default);
                    this.editBranchId = '';
                    this.$nextTick(() => {
                        this.editBranchId = String(detail.branch_id);
                    });
                    this.$dispatch('open-modal', 'edit-bank-detail-modal');
                },
            }"
        >
            {{-- Add Bank Detail Card --}}
            <x-ui.card title="Add Bank Detail" subtitle="Add company bank accounts for invoices, quotations, and customer transfers">
                <form method="POST" action="{{ route('admin.company.bank-details.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="_bank_form" value="create">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label for="add_bank_id" class="block text-sm font-medium text-navy-900">
                                Bank <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="add_bank_id"
                                name="bank_id"
                                x-model="addBankId"
                                x-on:change="addBranchId = ''"
                                required
                                @class([
                                    'block w-full rounded-lg border bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs transition-colors focus:outline-none focus:ring-2',
                                    'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20' => ! ($isCreateBankForm && $errors->has('bank_id')),
                                    'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' => $isCreateBankForm && $errors->has('bank_id'),
                                ])
                            >
                                <option value="">Select bank...</option>
                                @foreach ($banks as $bank)
                                    <option value="{{ $bank->id }}">{{ $bank->name }}</option>
                                @endforeach
                            </select>
                            @if ($isCreateBankForm)
                                @error('bank_id')
                                    <p class="text-xs text-rose-600 flex items-center gap-1">
                                        <x-ui.icon name="alert-circle" class="w-3.5 h-3.5" />
                                        <span>{{ $message }}</span>
                                    </p>
                                @enderror
                            @endif
                        </div>

                        <div class="space-y-1.5">
                            <label for="add_branch_id" class="block text-sm font-medium text-navy-900">
                                Branch <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="add_branch_id"
                                name="branch_id"
                                x-model="addBranchId"
                                :disabled="!addBankId"
                                required
                                @class([
                                    'block w-full rounded-lg border bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs transition-colors focus:outline-none focus:ring-2 disabled:bg-slate-100 disabled:text-slate-400',
                                    'border-slate-300 focus:border-brand-500 focus:ring-brand-500/20' => ! ($isCreateBankForm && $errors->has('branch_id')),
                                    'border-rose-400 focus:border-rose-500 focus:ring-rose-500/20' => $isCreateBankForm && $errors->has('branch_id'),
                                ])
                            >
                                <option value="">Select branch...</option>
                                <template x-for="branch in addBranches" :key="branch.id">
                                    <option :value="branch.id" x-text="branch.name" :selected="String(branch.id) === String(addBranchId)"></option>
                                </template>
                            </select>
                            @if ($isCreateBankForm)
                                @error('branch_id')
                                    <p class="text-xs text-rose-600 flex items-center gap-1">
                                        <x-ui.icon name="alert-circle" class="w-3.5 h-3.5" />
                                        <span>{{ $message }}</span>
                                    </p>
                                @enderror
                            @endif
                        </div>

                        <x-ui.input
                            id="add_account_number"
                            label="Account Number"
                            name="account_number"
                            :value="$isCreateBankForm ? old('account_number') : ''"
                            :error="$isCreateBankForm ? $errors->first('account_number') : null"
                            placeholder="e.g., 000123456789"
                            required
                        />

                        <x-ui.input
                            id="add_account_holder_name"
                            label="Account Holder Name"
                            name="account_holder_name"
                            :value="$isCreateBankForm ? old('account_holder_name') : ''"
                            :error="$isCreateBankForm ? $errors->first('account_holder_name') : null"
                            placeholder="e.g., NetWatch CCTV & Network Solutions (Pvt) Ltd"
                            required
                        />
                    </div>

                    <div class="pt-1 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                            <input type="hidden" name="is_default" value="0">
                            <input
                                type="checkbox"
                                name="is_default"
                                value="1"
                                @checked($isCreateBankForm && (bool) old('is_default'))
                                class="rounded border-slate-300 text-brand-600 focus:ring-brand-500/20"
                            >
                            <span>Set as default bank account</span>
                        </label>

                        <x-ui.button type="submit" variant="primary" icon="plus">Add Bank Detail</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            {{-- Saved Bank Details Card --}}
            @if ($bankDetails->isEmpty())
                <x-ui.card title="Saved Bank Details" subtitle="0 bank accounts configured">
                    <x-ui.empty-state
                        icon="landmark"
                        title="No Bank Details Added"
                        description="Use the Add Bank Detail card above to register your company bank accounts."
                    />
                </x-ui.card>
            @else
                <x-ui.card title="Saved Bank Details" subtitle="{{ $bankDetails->count() }} bank account(s) configured" :padding="false">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50/80 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Bank</th>
                                    <th class="px-5 py-3">Branch</th>
                                    <th class="px-5 py-3">Account Number</th>
                                    <th class="px-5 py-3">Account Holder Name</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($bankDetails as $bankDetail)
                                    <tr class="hover:bg-slate-50/80">
                                        <td class="px-5 py-3.5 font-semibold text-navy-900">
                                            {{ $bankDetail->bank?->name ?? '—' }}
                                            @if ($bankDetail->bank?->code)
                                                <span class="block text-[11px] font-mono font-normal text-slate-400">Code: {{ $bankDetail->bank->code }}</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-slate-700">{{ $bankDetail->branch?->name ?? '—' }}</td>
                                        <td class="px-5 py-3.5 font-mono text-xs text-slate-800">{{ $bankDetail->account_number }}</td>
                                        <td class="px-5 py-3.5 text-slate-700">{{ $bankDetail->account_holder_name }}</td>
                                        <td class="px-5 py-3.5">
                                            @if ($bankDetail->is_default)
                                                <x-ui.badge variant="success" dot>Default</x-ui.badge>
                                            @else
                                                <x-ui.badge variant="neutral">Secondary</x-ui.badge>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                @unless ($bankDetail->is_default)
                                                    <form method="POST" action="{{ route('admin.company.bank-details.default', $bankDetail) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <x-ui.button type="submit" size="xs" variant="secondary">Set Default</x-ui.button>
                                                    </form>
                                                @endunless
                                                <x-ui.button
                                                    type="button"
                                                    size="xs"
                                                    variant="outline"
                                                    icon="pencil"
                                                    x-on:click="openEditModal(savedDetails[{{ $bankDetail->id }}])"
                                                >
                                                    Edit
                                                </x-ui.button>
                                                <form method="POST" action="{{ route('admin.company.bank-details.destroy', $bankDetail) }}" onsubmit="return confirm('Delete this bank detail?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2"></x-ui.button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.card>
            @endif

            {{-- Edit Bank Detail Modal --}}
            <x-ui.modal name="edit-bank-detail-modal" title="Edit Bank Detail" maxWidth="md">
                <form method="POST" :action="editAction" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_bank_form" value="edit">

                    @if ($isEditBankForm && $errors->any())
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700 space-y-1">
                            @foreach ($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif

                    <div class="space-y-1.5">
                        <label for="edit_bank_id" class="block text-sm font-medium text-navy-900">
                            Bank <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="edit_bank_id"
                            name="bank_id"
                            x-model="editBankId"
                            x-on:change="editBranchId = ''"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                        >
                            <option value="">Select bank...</option>
                            @foreach ($banks as $bank)
                                <option value="{{ $bank->id }}">{{ $bank->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label for="edit_branch_id" class="block text-sm font-medium text-navy-900">
                            Branch <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="edit_branch_id"
                            name="branch_id"
                            x-model="editBranchId"
                            :disabled="!editBankId"
                            required
                            class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20 disabled:bg-slate-100 disabled:text-slate-400"
                        >
                            <option value="">Select branch...</option>
                            <template x-for="branch in editBranches" :key="branch.id">
                                <option :value="branch.id" x-text="branch.name" :selected="String(branch.id) === String(editBranchId)"></option>
                            </template>
                        </select>
                    </div>

                    <x-ui.input id="edit_account_number" label="Account Number" name="account_number" x-model="editAccountNumber" :error="$isEditBankForm ? $errors->first('account_number') : null" required />
                    <x-ui.input id="edit_account_holder_name" label="Account Holder Name" name="account_holder_name" x-model="editAccountHolderName" :error="$isEditBankForm ? $errors->first('account_holder_name') : null" required />

                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                        <input type="hidden" name="is_default" value="0">
                        <input
                            type="checkbox"
                            name="is_default"
                            value="1"
                            x-model="editIsDefault"
                            class="rounded border-slate-300 text-brand-600 focus:ring-brand-500/20"
                        >
                        <span>Set as default bank account</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="outline" x-on:click="$dispatch('close-modal', 'edit-bank-detail-modal')">Cancel</x-ui.button>
                        <x-ui.button type="submit" variant="primary" icon="save">Save Changes</x-ui.button>
                    </div>
                </form>
            </x-ui.modal>
        </div>
    </div>
</x-layouts.app>
