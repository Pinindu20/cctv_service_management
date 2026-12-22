@props([
    'actionUrl',
    'materials' => [],
    'expenses' => [],
    'catalogMaterials' => [],
    'catalogExpenses' => [],
    'currency' => 'LKR',
])

@php
    $initialMaterials = collect($materials)->map(fn ($m) => [
        'id' => $m->id,
        'material_id' => $m->material_id ? (string) $m->material_id : '',
        'material_name' => (string) $m->material_name,
        'part_code' => (string) ($m->part_code ?? ''),
        'quantity' => number_format((float) $m->quantity, 2, '.', ''),
        'unit' => (string) ($m->unit ?: 'pcs'),
        'unit_cost' => number_format((float) ($m->unit_cost ?? 0), 2, '.', ''),
        'notes' => (string) ($m->notes ?? ''),
        'is_custom' => empty($m->material_id),
        'save_to_catalog' => false,
    ])->values();

    $initialExpenses = collect($expenses)->map(fn ($e) => [
        'id' => $e->id,
        'expense_id' => $e->expense_id ? (string) $e->expense_id : '',
        'expense_name' => (string) $e->expense_name,
        'price' => number_format((float) $e->price, 2, '.', ''),
        'notes' => (string) ($e->notes ?? ''),
        'is_custom' => empty($e->expense_id),
        'save_to_catalog' => false,
    ])->values();

    $catalogMaterialsJson = collect($catalogMaterials)->map(fn ($m) => [
        'id' => (string) $m->id,
        'name' => $m->name,
        'part_code' => $m->part_code ?? '',
        'default_unit' => $m->default_unit ?: 'pcs',
        'default_unit_cost' => $m->default_unit_cost !== null ? number_format((float) $m->default_unit_cost, 2, '.', '') : '0.00',
    ])->values();

    $catalogExpensesJson = collect($catalogExpenses)->map(fn ($e) => [
        'id' => (string) $e->id,
        'name' => $e->name,
        'default_price' => $e->default_price !== null ? number_format((float) $e->default_price, 2, '.', '') : '0.00',
    ])->values();
@endphp

<div
    x-data="{
        open: false,
        reopenPreviewType: '',
        materials: @js($initialMaterials),
        expenses: @js($initialExpenses),
        catalogMaterials: @js($catalogMaterialsJson),
        catalogExpenses: @js($catalogExpensesJson),
        currency: @js($currency),
        openModal(detail) {
            this.reopenPreviewType = (detail && detail.reopen_preview_type) ? detail.reopen_preview_type : '';
            this.open = true;
        },
        addMaterialRow(isCustom = false) {
            this.materials.push({
                id: null,
                material_id: '',
                material_name: '',
                part_code: '',
                quantity: '1.00',
                unit: 'pcs',
                unit_cost: '0.00',
                notes: '',
                is_custom: isCustom,
                save_to_catalog: isCustom,
            });
        },
        removeMaterialRow(idx) {
            this.materials.splice(idx, 1);
        },
        onSelectCatalogMaterial(row, id) {
            const found = this.catalogMaterials.find(m => m.id === String(id));
            if (found) {
                row.material_id = found.id;
                row.material_name = found.name;
                row.part_code = found.part_code || '';
                row.unit = found.default_unit || 'pcs';
                row.unit_cost = found.default_unit_cost || '0.00';
            }
        },
        toggleMaterialCustom(row, custom) {
            row.is_custom = custom;
            row.save_to_catalog = custom;
            if (custom) {
                row.material_id = '';
            }
        },
        addExpenseRow(isCustom = false) {
            this.expenses.push({
                id: null,
                expense_id: '',
                expense_name: '',
                price: '0.00',
                notes: '',
                is_custom: isCustom,
                save_to_catalog: isCustom,
            });
        },
        removeExpenseRow(idx) {
            this.expenses.splice(idx, 1);
        },
        onSelectCatalogExpense(row, id) {
            const found = this.catalogExpenses.find(e => e.id === String(id));
            if (found) {
                row.expense_id = found.id;
                row.expense_name = found.name;
                row.price = found.default_price || '0.00';
            }
        },
        toggleExpenseCustom(row, custom) {
            row.is_custom = custom;
            row.save_to_catalog = custom;
            if (custom) {
                row.expense_id = '';
            }
        },
        materialsSubtotal() {
            return this.materials.reduce((sum, m) => {
                const qty = parseFloat(m.quantity) || 0;
                const cost = parseFloat(m.unit_cost) || 0;
                return sum + (qty * cost);
            }, 0);
        },
        expensesSubtotal() {
            return this.expenses.reduce((sum, e) => sum + (parseFloat(e.price) || 0), 0);
        },
        grandTotal() {
            return this.materialsSubtotal() + this.expensesSubtotal();
        },
        fmt(val) {
            return (parseFloat(val) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    }"
    x-on:open-edit-billing-modal.window="openModal($event.detail)"
    x-on:keydown.escape.window="open = false"
    x-effect="if (open) document.body.classList.add('overflow-hidden'); else document.body.classList.remove('overflow-hidden')"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[60] flex flex-col w-screen h-screen bg-slate-50"
    style="width: 100vw; height: 100vh;"
    role="dialog"
    aria-modal="true"
>
    <form method="POST" action="{{ $actionUrl }}" class="flex flex-col h-full">
        @csrf
        @method('PUT')
        <input type="hidden" name="reopen_preview_type" :value="reopenPreviewType">

        {{-- Header --}}
        <div class="shrink-0 px-5 py-3.5 border-b border-slate-200 bg-white flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-semibold text-navy-950">Edit Quotation &amp; Invoice Items</h3>
                <p class="text-xs text-slate-500">Update used materials and other expenses. Totals and PDFs update automatically.</p>
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    x-on:click="open = false"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-brand-700 cursor-pointer"
                >
                    <x-ui.icon name="save" class="w-3.5 h-3.5" />
                    Save Changes
                </button>
            </div>
        </div>

        {{-- Scrollable Body --}}
        <div class="flex-1 min-h-0 overflow-y-auto p-4 sm:p-6">
            <div class="max-w-6xl mx-auto space-y-6">
                {{-- Materials Section --}}
                <div class="rounded-xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/60 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-sm font-bold text-navy-900">Used Materials (<span x-text="materials.length"></span>)</h4>
                            <p class="text-[11px] text-slate-500">Pick from catalog or add custom material items.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" x-on:click="addMaterialRow(false)" class="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 cursor-pointer">
                                <x-ui.icon name="plus" class="w-3.5 h-3.5" />
                                Add Material
                            </button>
                            <button type="button" x-on:click="addMaterialRow(true)" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-slate-50 cursor-pointer">
                                + New Custom
                            </button>
                        </div>
                    </div>

                    <div class="p-4 space-y-3">
                        <template x-if="materials.length === 0">
                            <p class="text-xs text-slate-500 italic text-center py-4">No materials added. Click "Add Material" to add one.</p>
                        </template>

                        <template x-for="(row, idx) in materials" :key="idx">
                            <div class="rounded-lg border border-slate-200 bg-slate-50/40 p-3 space-y-2.5">
                                <input type="hidden" :name="`materials[${idx}][id]`" :value="row.id ?? ''">
                                <input type="hidden" :name="`materials[${idx}][save_to_catalog]`" :value="row.save_to_catalog ? 1 : 0">

                                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end">
                                    <div class="md:col-span-4 space-y-1">
                                        <div class="flex items-center justify-between">
                                            <label class="text-[11px] font-semibold text-slate-700">Material *</label>
                                            <button type="button" x-on:click="toggleMaterialCustom(row, !row.is_custom)" class="text-[10px] font-semibold text-brand-600 hover:text-brand-700 cursor-pointer" x-text="row.is_custom ? 'Select from catalog' : '+ Custom name'"></button>
                                        </div>
                                        <template x-if="!row.is_custom">
                                            <select
                                                :name="`materials[${idx}][material_id]`"
                                                x-model="row.material_id"
                                                x-on:change="onSelectCatalogMaterial(row, $event.target.value)"
                                                required
                                                class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900"
                                            >
                                                <option value="">Select material...</option>
                                                <template x-for="item in catalogMaterials" :key="item.id">
                                                    <option :value="item.id" :selected="String(row.material_id) === String(item.id)" x-text="item.part_code ? `${item.name} (${item.part_code})` : item.name"></option>
                                                </template>
                                            </select>
                                        </template>
                                        <template x-if="row.is_custom">
                                            <input
                                                type="text"
                                                :name="`materials[${idx}][material_name]`"
                                                x-model="row.material_name"
                                                required
                                                placeholder="Material name"
                                                class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900"
                                            />
                                        </template>
                                        <template x-if="!row.is_custom">
                                            <input type="hidden" :name="`materials[${idx}][material_name]`" :value="row.material_name">
                                        </template>
                                    </div>

                                    <div class="md:col-span-2">
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Part Code</label>
                                        <input type="text" :name="`materials[${idx}][part_code]`" x-model="row.part_code" placeholder="SKU" class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900" />
                                    </div>

                                    <div class="md:col-span-1">
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Qty *</label>
                                        <input type="number" step="0.01" min="0.01" :name="`materials[${idx}][quantity]`" x-model="row.quantity" required class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900" />
                                    </div>

                                    <div class="md:col-span-1">
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Unit *</label>
                                        <input type="text" :name="`materials[${idx}][unit]`" x-model="row.unit" required class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900" />
                                    </div>

                                    <div class="md:col-span-2">
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">Unit Cost ({{ $currency }}) *</label>
                                        <input type="number" step="0.01" min="0" :name="`materials[${idx}][unit_cost]`" x-model="row.unit_cost" required class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 text-right" />
                                    </div>

                                    <div class="md:col-span-2 flex items-center justify-between gap-2">
                                        <div class="text-right flex-1">
                                            <span class="block text-[10px] text-slate-500">Line Total</span>
                                            <span class="text-xs font-bold text-navy-900" x-text="fmt((parseFloat(row.quantity) || 0) * (parseFloat(row.unit_cost) || 0))"></span>
                                        </div>
                                        <button type="button" x-on:click="removeMaterialRow(idx)" class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer" title="Remove material">
                                            <x-ui.icon name="trash-2" class="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <input type="text" :name="`materials[${idx}][notes]`" x-model="row.notes" placeholder="Optional notes..." class="block w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] text-slate-700" />
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex justify-between items-center text-xs">
                        <span class="font-semibold text-slate-600">Materials Subtotal</span>
                        <span class="font-bold text-navy-900" x-text="`${currency} ${fmt(materialsSubtotal())}`"></span>
                    </div>
                </div>

                {{-- Expenses Section --}}
                <div class="rounded-xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/60 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-sm font-bold text-navy-900">Other Expenses (<span x-text="expenses.length"></span>)</h4>
                            <p class="text-[11px] text-slate-500">Pick from catalog or add custom expense items.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" x-on:click="addExpenseRow(false)" class="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 cursor-pointer">
                                <x-ui.icon name="plus" class="w-3.5 h-3.5" />
                                Add Expense
                            </button>
                            <button type="button" x-on:click="addExpenseRow(true)" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-navy-900 hover:bg-slate-50 cursor-pointer">
                                + New Custom
                            </button>
                        </div>
                    </div>

                    <div class="p-4 space-y-3">
                        <template x-if="expenses.length === 0">
                            <p class="text-xs text-slate-500 italic text-center py-4">No other expenses added. Click "Add Expense" to add one.</p>
                        </template>

                        <template x-for="(row, idx) in expenses" :key="idx">
                            <div class="rounded-lg border border-slate-200 bg-slate-50/40 p-3 grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end">
                                <input type="hidden" :name="`expenses[${idx}][id]`" :value="row.id ?? ''">
                                <input type="hidden" :name="`expenses[${idx}][save_to_catalog]`" :value="row.save_to_catalog ? 1 : 0">

                                <div class="md:col-span-5 space-y-1">
                                    <div class="flex items-center justify-between">
                                        <label class="text-[11px] font-semibold text-slate-700">Expense Name *</label>
                                        <button type="button" x-on:click="toggleExpenseCustom(row, !row.is_custom)" class="text-[10px] font-semibold text-brand-600 hover:text-brand-700 cursor-pointer" x-text="row.is_custom ? 'Select from catalog' : '+ Custom name'"></button>
                                    </div>
                                    <template x-if="!row.is_custom">
                                        <select
                                            :name="`expenses[${idx}][expense_id]`"
                                            x-model="row.expense_id"
                                            x-on:change="onSelectCatalogExpense(row, $event.target.value)"
                                            required
                                            class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900"
                                        >
                                            <option value="">Select expense...</option>
                                            <template x-for="item in catalogExpenses" :key="item.id">
                                                <option :value="item.id" :selected="String(row.expense_id) === String(item.id)" x-text="item.default_price ? `${item.name} (${item.default_price})` : item.name"></option>
                                            </template>
                                        </select>
                                    </template>
                                    <template x-if="row.is_custom">
                                        <input
                                            type="text"
                                            :name="`expenses[${idx}][expense_name]`"
                                            x-model="row.expense_name"
                                            required
                                            placeholder="Expense name"
                                            class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900"
                                        />
                                    </template>
                                    <template x-if="!row.is_custom">
                                        <input type="hidden" :name="`expenses[${idx}][expense_name]`" :value="row.expense_name">
                                    </template>
                                </div>

                                <div class="md:col-span-4">
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Notes</label>
                                    <input type="text" :name="`expenses[${idx}][notes]`" x-model="row.notes" placeholder="Optional details..." class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900" />
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Price ({{ $currency }}) *</label>
                                    <input type="number" step="0.01" min="0" :name="`expenses[${idx}][price]`" x-model="row.price" required class="block w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 text-right" />
                                </div>

                                <div class="md:col-span-1 flex justify-end">
                                    <button type="button" x-on:click="removeExpenseRow(idx)" class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer" title="Remove expense">
                                        <x-ui.icon name="trash-2" class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="px-5 py-3 border-t border-slate-100 bg-slate-50 flex justify-between items-center text-xs">
                        <span class="font-semibold text-slate-600">Expenses Subtotal</span>
                        <span class="font-bold text-navy-900" x-text="`${currency} ${fmt(expensesSubtotal())}`"></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Grand Total Footer Bar --}}
        <div class="shrink-0 px-5 py-3.5 border-t border-slate-200 bg-navy-950 text-white flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-6 text-xs">
                <div>
                    <span class="text-slate-400">Materials:</span>
                    <span class="font-semibold ml-1" x-text="`${currency} ${fmt(materialsSubtotal())}`"></span>
                </div>
                <div>
                    <span class="text-slate-400">Expenses:</span>
                    <span class="font-semibold ml-1" x-text="`${currency} ${fmt(expensesSubtotal())}`"></span>
                </div>
                <div class="text-sm font-bold text-emerald-400">
                    Grand Total: <span x-text="`${currency} ${fmt(grandTotal())}`"></span>
                </div>
            </div>
            <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-5 py-2 text-xs font-bold text-navy-950 hover:bg-emerald-400 cursor-pointer"
            >
                <x-ui.icon name="save" class="w-3.5 h-3.5" />
                Save &amp; Update PDFs
            </button>
        </div>
    </form>
</div>
