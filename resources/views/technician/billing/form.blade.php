@php
    $isEdit = $document !== null;
    $pageTitle = $isEdit ? 'Edit Direct Billing Document' : 'New Direct Invoice / Quotation';
    $actionUrl = $isEdit
        ? route('technician.billing.update', $document)
        : route('technician.billing.store');

    $initialCustomerMode = old('customer_mode', $document?->customer_mode ?? ($preselectedCustomerId ? 'existing' : 'walk_in'));
    $initialCustomerId = old('customer_id', $document?->customer_id ?? $preselectedCustomerId ?? '');
    $initialWorksiteId = old('worksite_id', $document?->worksite_id ?? '');
    $initialDocType = old('document_type', $document?->document_type ?? 'invoice');

    $initialMaterials = old('materials');
    if ($initialMaterials === null) {
        $initialMaterials = $document
            ? $document->materials->map(fn ($m) => [
                'material_id' => $m->material_id ? (string) $m->material_id : '',
                'material_name' => $m->material_name,
                'part_code' => $m->part_code ?? '',
                'quantity' => (float) $m->quantity,
                'unit' => $m->unit,
                'unit_cost' => (float) $m->unit_cost,
                'notes' => $m->notes ?? '',
                'save_to_catalog' => false,
            ])->values()->all()
            : [];
    }

    $initialExpenses = old('expenses');
    if ($initialExpenses === null) {
        $initialExpenses = $document
            ? $document->expenses->map(fn ($e) => [
                'expense_id' => $e->expense_id ? (string) $e->expense_id : '',
                'expense_name' => $e->expense_name,
                'price' => (float) $e->price,
                'notes' => $e->notes ?? '',
                'save_to_catalog' => false,
            ])->values()->all()
            : [];
    }

    $catalogMaterials = $materials->map(fn ($m) => [
        'id' => (string) $m->id,
        'name' => $m->name,
        'part_code' => $m->part_code ?? '',
        'default_unit' => $m->default_unit ?: 'pcs',
        'default_unit_cost' => $m->default_unit_cost !== null ? (float) $m->default_unit_cost : 0,
    ])->values()->all();

    $catalogExpenses = $expenses->map(fn ($e) => [
        'id' => (string) $e->id,
        'name' => $e->name,
        'default_price' => $e->default_price !== null ? (float) $e->default_price : 0,
    ])->values()->all();
@endphp

<x-layouts.app :title="$pageTitle" subtitle="Create an invoice or quotation without going through the complaint process">
    <x-slot:headerActions>
        <x-ui.button :href="route('technician.billing.index')" variant="outline" size="sm" icon="arrow-left">
            Back to Direct Billing
        </x-ui.button>
    </x-slot:headerActions>

    @if ($errors->any())
        <x-ui.alert variant="danger" title="Please fix the following errors" class="mb-5">
            <ul class="list-disc pl-5 text-sm space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <form
        method="POST"
        action="{{ $actionUrl }}"
        class="space-y-6"
        x-data="{
            isEdit: @js($isEdit),
            documentType: @js($initialDocType),
            customerMode: @js($initialCustomerMode),
            customerId: @js((string) $initialCustomerId),
            worksiteId: @js((string) $initialWorksiteId),
            customers: @js($customers),
            catalogMaterials: @js($catalogMaterials),
            catalogExpenses: @js($catalogExpenses),
            materials: @js(array_values($initialMaterials)),
            expenses: @js(array_values($initialExpenses)),
            nextUid: 1,
            currency: @js($currency),
            init() {
                this.materials = this.materials.map(r => ({ ...r, _uid: r._uid ?? this.nextUid++ }));
                this.expenses = this.expenses.map(r => ({ ...r, _uid: r._uid ?? this.nextUid++ }));
                if (this.materials.length === 0 && this.expenses.length === 0) {
                    this.addMaterial();
                }
            },
            get selectedCustomer() {
                return this.customers.find(c => String(c.id) === String(this.customerId)) || null;
            },
            get worksiteOptions() {
                return this.selectedCustomer ? (this.selectedCustomer.worksites || []) : [];
            },
            onCustomerChanged() {
                const valid = this.worksiteOptions.some(w => String(w.id) === String(this.worksiteId));
                if (!valid) this.worksiteId = '';
            },
            addMaterial() {
                this.materials.unshift({
                    _uid: this.nextUid++,
                    material_id: '',
                    material_name: '',
                    part_code: '',
                    quantity: 1,
                    unit: 'pcs',
                    unit_cost: 0,
                    notes: '',
                    save_to_catalog: false,
                });
            },
            removeMaterial(idx) {
                this.materials.splice(idx, 1);
            },
            onMaterialSelected(row) {
                const match = this.catalogMaterials.find(m => String(m.id) === String(row.material_id));
                if (!match) return;
                row.material_name = match.name;
                row.part_code = match.part_code || '';
                row.unit = match.default_unit || 'pcs';
                row.unit_cost = Number(match.default_unit_cost || 0).toFixed(2);
                row.save_to_catalog = false;
            },
            addExpense() {
                this.expenses.unshift({
                    _uid: this.nextUid++,
                    expense_id: '',
                    expense_name: '',
                    price: 0,
                    notes: '',
                    save_to_catalog: false,
                });
            },
            removeExpense(idx) {
                this.expenses.splice(idx, 1);
            },
            onExpenseSelected(row) {
                const match = this.catalogExpenses.find(e => String(e.id) === String(row.expense_id));
                if (!match) return;
                row.expense_name = match.name;
                row.price = Number(match.default_price || 0).toFixed(2);
                row.save_to_catalog = false;
            },
            lineTotal(row) {
                return (Number(row.quantity || 0) * Number(row.unit_cost || 0));
            },
            get materialsSubtotal() {
                return this.materials.reduce((sum, r) => sum + this.lineTotal(r), 0);
            },
            get expensesSubtotal() {
                return this.expenses.reduce((sum, r) => sum + Number(r.price || 0), 0);
            },
            get grandTotal() {
                return this.materialsSubtotal + this.expensesSubtotal;
            },
            formatMoney(val) {
                return this.currency + ' ' + Number(val || 0).toFixed(2);
            }
        }"
    >
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        {{-- Document & Customer Type --}}
        <x-ui.card title="Document &amp; Customer Details">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Document Type</label>
                    <input type="hidden" name="document_type" :value="documentType">
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            :disabled="isEdit"
                            x-on:click="documentType = 'invoice'"
                            :class="documentType === 'invoice'
                                ? 'border-emerald-600 bg-emerald-50 text-emerald-800 ring-2 ring-emerald-500/20'
                                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors disabled:opacity-60 cursor-pointer"
                        >
                            Invoice
                        </button>
                        <button
                            type="button"
                            :disabled="isEdit"
                            x-on:click="documentType = 'quotation'"
                            :class="documentType === 'quotation'
                                ? 'border-brand-600 bg-brand-50 text-brand-800 ring-2 ring-brand-500/20'
                                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors disabled:opacity-60 cursor-pointer"
                        >
                            Quotation
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1.5">Customer Mode</label>
                    <input type="hidden" name="customer_mode" :value="customerMode">
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            x-on:click="customerMode = 'walk_in'"
                            :class="customerMode === 'walk_in'
                                ? 'border-navy-800 bg-navy-900 text-white'
                                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors cursor-pointer"
                        >
                            Walk-in Customer
                        </button>
                        <button
                            type="button"
                            x-on:click="customerMode = 'existing'"
                            :class="customerMode === 'existing'
                                ? 'border-brand-600 bg-brand-600 text-white'
                                : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold transition-colors cursor-pointer"
                        >
                            Existing Customer
                        </button>
                    </div>
                </div>
            </div>

            {{-- Existing Customer Picker --}}
            <div x-show="customerMode === 'existing'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label for="customer_id" class="block text-xs font-semibold text-slate-600 mb-1">Select Customer *</label>
                    <select
                        id="customer_id"
                        name="customer_id"
                        x-model="customerId"
                        x-on:change="onCustomerChanged()"
                        :disabled="customerMode !== 'existing'"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    >
                        <option value="">-- Choose customer --</option>
                        <template x-for="cust in customers" :key="cust.id">
                            <option :value="String(cust.id)" :selected="String(cust.id) === String(customerId)" x-text="`${cust.name} (${cust.customer_code})`"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="worksite_id" class="block text-xs font-semibold text-slate-600 mb-1">Worksite (Optional)</label>
                    <select
                        id="worksite_id"
                        name="worksite_id"
                        x-model="worksiteId"
                        :disabled="customerMode !== 'existing' || worksiteOptions.length === 0"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    >
                        <option value="">-- None / Billing address --</option>
                        <template x-for="site in worksiteOptions" :key="site.id">
                            <option :value="String(site.id)" :selected="String(site.id) === String(worksiteId)" x-text="`${site.site_name} (${site.site_code})`"></option>
                        </template>
                    </select>
                </div>
            </div>

            {{-- Walk-in Customer Fields --}}
            <div x-show="customerMode === 'walk_in'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label for="customer_name" class="block text-xs font-semibold text-slate-600 mb-1">Customer Name (Optional)</label>
                    <input
                        id="customer_name"
                        type="text"
                        name="customer_name"
                        value="{{ old('customer_name', $document?->customer_name ?? '') }}"
                        placeholder="Walk-in Customer"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
                <div>
                    <label for="customer_phone" class="block text-xs font-semibold text-slate-600 mb-1">Phone (Optional)</label>
                    <input
                        id="customer_phone"
                        type="text"
                        name="customer_phone"
                        value="{{ old('customer_phone', $document?->customer_phone ?? '') }}"
                        placeholder="07XXXXXXXX"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
                <div>
                    <label for="customer_email" class="block text-xs font-semibold text-slate-600 mb-1">Email (Optional)</label>
                    <input
                        id="customer_email"
                        type="email"
                        name="customer_email"
                        value="{{ old('customer_email', $document?->customer_email ?? '') }}"
                        placeholder="customer@example.com"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
                <div>
                    <label for="customer_address" class="block text-xs font-semibold text-slate-600 mb-1">Address (Optional)</label>
                    <input
                        id="customer_address"
                        type="text"
                        name="customer_address"
                        value="{{ old('customer_address', $document?->customer_address ?? '') }}"
                        placeholder="Street, city..."
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
            </div>

            {{-- Title & Notes --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label for="title" class="block text-xs font-semibold text-slate-600 mb-1">Job / Sale Title *</label>
                    <input
                        id="title"
                        type="text"
                        name="title"
                        required
                        value="{{ old('title', $document?->title ?? '') }}"
                        placeholder="e.g., Immediate Camera Cable Replacement / Counter Sale"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
                <div>
                    <label for="notes" class="block text-xs font-semibold text-slate-600 mb-1">Notes (Optional)</label>
                    <input
                        id="notes"
                        type="text"
                        name="notes"
                        value="{{ old('notes', $document?->notes ?? '') }}"
                        placeholder="Warranty, payment terms, or remarks..."
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
            </div>
        </x-ui.card>

        {{-- Materials Section --}}
        <x-ui.card title="Materials / Items" subtitle="Select from the catalog (auto-fills unit and price) or enter a custom item">
            <x-slot:actions>
                <x-ui.button type="button" variant="outline" size="xs" icon="plus" x-on:click="addMaterial()">
                    Add Material
                </x-ui.button>
            </x-slot:actions>

            <div class="space-y-3">
                <template x-if="materials.length === 0">
                    <p class="text-sm text-slate-500">No materials added yet. Click &ldquo;Add Material&rdquo; or add service charges below.</p>
                </template>

                <template x-for="(row, index) in materials" :key="row._uid">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catalog Material</label>
                                <select
                                    :name="`materials[${index}][material_id]`"
                                    x-model="row.material_id"
                                    x-on:change="onMaterialSelected(row)"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none"
                                >
                                    <option value="">-- Custom / New Material --</option>
                                    <template x-for="mat in catalogMaterials" :key="mat.id">
                                        <option :value="mat.id" :selected="String(mat.id) === String(row.material_id)" x-text="mat.part_code ? `${mat.name} (${mat.part_code})` : mat.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="md:col-span-3">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Material Name *</label>
                                <input
                                    type="text"
                                    :name="`materials[${index}][material_name]`"
                                    x-model="row.material_name"
                                    required
                                    placeholder="Material name"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-1">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Qty *</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    :name="`materials[${index}][quantity]`"
                                    x-model="row.quantity"
                                    required
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs text-right font-mono text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-1">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Unit *</label>
                                <input
                                    type="text"
                                    :name="`materials[${index}][unit]`"
                                    x-model="row.unit"
                                    required
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Unit Price *</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :name="`materials[${index}][unit_cost]`"
                                    x-model="row.unit_cost"
                                    required
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-right font-mono text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-1 flex items-center justify-end gap-1">
                                <button
                                    type="button"
                                    x-on:click="removeMaterial(index)"
                                    class="rounded-lg border border-rose-200 bg-rose-50 p-2 text-rose-600 hover:bg-rose-100 cursor-pointer"
                                    title="Remove material"
                                >
                                    <x-ui.icon name="trash-2" class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex flex-wrap items-center gap-3">
                                <input
                                    type="text"
                                    :name="`materials[${index}][part_code]`"
                                    x-model="row.part_code"
                                    placeholder="Part code (optional)"
                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-900"
                                />
                                <input
                                    type="text"
                                    :name="`materials[${index}][notes]`"
                                    x-model="row.notes"
                                    placeholder="Notes (optional)"
                                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-900"
                                />
                                <label x-show="!row.material_id" class="inline-flex items-center gap-1.5 text-slate-600 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        :name="`materials[${index}][save_to_catalog]`"
                                        value="1"
                                        x-model="row.save_to_catalog"
                                        class="rounded border-slate-300 text-brand-600"
                                    />
                                    <span>Save to catalog</span>
                                </label>
                            </div>
                            <span class="font-mono font-bold text-navy-900" x-text="'Line Total: ' + formatMoney(lineTotal(row))"></span>
                        </div>
                    </div>
                </template>
            </div>
        </x-ui.card>

        {{-- Expenses / Service Charges Section --}}
        <x-ui.card title="Service Charges &amp; Other Expenses" subtitle="Add labor, quick repair charges, transport, or other fees">
            <x-slot:actions>
                <x-ui.button type="button" variant="outline" size="xs" icon="plus" x-on:click="addExpense()">
                    Add Charge / Expense
                </x-ui.button>
            </x-slot:actions>

            <div class="space-y-3">
                <template x-if="expenses.length === 0">
                    <p class="text-sm text-slate-500">No service charges or expenses added.</p>
                </template>

                <template x-for="(row, index) in expenses" :key="row._uid">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catalog Expense / Charge</label>
                                <select
                                    :name="`expenses[${index}][expense_id]`"
                                    x-model="row.expense_id"
                                    x-on:change="onExpenseSelected(row)"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none"
                                >
                                    <option value="">-- Custom / New Charge --</option>
                                    <template x-for="exp in catalogExpenses" :key="exp.id">
                                        <option :value="exp.id" :selected="String(exp.id) === String(row.expense_id)" x-text="exp.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Description *</label>
                                <input
                                    type="text"
                                    :name="`expenses[${index}][expense_name]`"
                                    x-model="row.expense_name"
                                    required
                                    placeholder="e.g., Quick Repair Fee"
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-3">
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Price *</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :name="`expenses[${index}][price]`"
                                    x-model="row.price"
                                    required
                                    class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs text-right font-mono text-slate-900 focus:border-brand-500 focus:outline-none"
                                />
                            </div>
                            <div class="md:col-span-1 flex items-center justify-end">
                                <button
                                    type="button"
                                    x-on:click="removeExpense(index)"
                                    class="rounded-lg border border-rose-200 bg-rose-50 p-2 text-rose-600 hover:bg-rose-100 cursor-pointer"
                                    title="Remove charge"
                                >
                                    <x-ui.icon name="trash-2" class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <input
                                type="text"
                                :name="`expenses[${index}][notes]`"
                                x-model="row.notes"
                                placeholder="Notes (optional)"
                                class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-900"
                            />
                            <label x-show="!row.expense_id" class="inline-flex items-center gap-1.5 text-slate-600 cursor-pointer">
                                <input
                                    type="checkbox"
                                    :name="`expenses[${index}][save_to_catalog]`"
                                    value="1"
                                    x-model="row.save_to_catalog"
                                    class="rounded border-slate-300 text-brand-600"
                                />
                                <span>Save to catalog</span>
                            </label>
                        </div>
                    </div>
                </template>
            </div>
        </x-ui.card>

        {{-- Summary & Submit --}}
        <x-ui.card title="Totals &amp; Save">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                <div class="space-y-1 text-sm">
                    <div class="flex items-center justify-between gap-8 text-slate-600">
                        <span>Materials Subtotal</span>
                        <span class="font-mono font-semibold text-navy-900" x-text="formatMoney(materialsSubtotal)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-8 text-slate-600">
                        <span>Service Charges Subtotal</span>
                        <span class="font-mono font-semibold text-navy-900" x-text="formatMoney(expensesSubtotal)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-8 text-base font-bold text-navy-950 border-t border-slate-200 pt-1.5">
                        <span>Grand Total</span>
                        <span class="font-mono text-emerald-700" x-text="formatMoney(grandTotal)"></span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button :href="route('technician.billing.index')" variant="outline" size="md">Cancel</x-ui.button>
                    <x-ui.button type="submit" variant="primary" size="md" icon="receipt">
                        <span x-text="isEdit ? 'Save Changes' : (documentType === 'quotation' ? 'Create Quotation' : 'Create Invoice')"></span>
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </form>
</x-layouts.app>
