<x-layouts.app title="Direct Billing" subtitle="Create standalone quotations and invoices for walk-in sales, quick repairs, or existing customers without a complaint">
    <x-slot:headerActions>
        <x-ui.button :href="route('technician.billing.create')" variant="primary" size="sm" icon="plus">
            New Invoice / Quote
        </x-ui.button>
    </x-slot:headerActions>

    <div class="space-y-6">
        {{-- Filters --}}
        <x-ui.card title="Filter Documents">
            <form method="GET" action="{{ route('technician.billing.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <div>
                    <label for="search" class="block text-xs font-semibold text-slate-600 mb-1">Search</label>
                    <input
                        id="search"
                        type="text"
                        name="search"
                        value="{{ $filters['search'] ?? '' }}"
                        placeholder="INV / QTN #, customer, phone, title..."
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    />
                </div>
                <div>
                    <label for="document_type" class="block text-xs font-semibold text-slate-600 mb-1">Document Type</label>
                    <select
                        id="document_type"
                        name="document_type"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    >
                        <option value="">All Types</option>
                        <option value="invoice" @selected(($filters['document_type'] ?? '') === 'invoice')>Invoice</option>
                        <option value="quotation" @selected(($filters['document_type'] ?? '') === 'quotation')>Quotation</option>
                    </select>
                </div>
                <div>
                    <label for="customer_mode" class="block text-xs font-semibold text-slate-600 mb-1">Customer Type</label>
                    <select
                        id="customer_mode"
                        name="customer_mode"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                    >
                        <option value="">All Customers</option>
                        <option value="walk_in" @selected(($filters['customer_mode'] ?? '') === 'walk_in')>Walk-in / Non-System</option>
                        <option value="existing" @selected(($filters['customer_mode'] ?? '') === 'existing')>Existing Customer</option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="sm" icon="filter">Filter</x-ui.button>
                    <x-ui.button :href="route('technician.billing.index')" variant="outline" size="sm">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Documents Table --}}
        @if ($documents->isEmpty())
            <x-ui.card>
                <x-ui.empty-state
                    icon="receipt"
                    title="No Direct Billing Documents"
                    description="Create a quotation or invoice for a walk-in material sale, quick repair, or existing customer without logging a complaint."
                >
                    <x-ui.button :href="route('technician.billing.create')" variant="primary" size="sm" icon="plus">
                        Create First Document
                    </x-ui.button>
                </x-ui.empty-state>
            </x-ui.card>
        @else
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Document #</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Customer</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Title / Items</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Issued</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Grand Total</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                    </tr>
                </x-slot:head>

                @foreach ($documents as $doc)
                    @php
                        $primaryType = $doc->resolvedDocumentType() ?? 'invoice';
                        $invoice = $doc->customerInvoice;
                    @endphp
                    <tr class="hover:bg-slate-50/80 align-top">
                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <div class="flex flex-col gap-1">
                                @if ($doc->hasInvoice())
                                    <span class="font-mono text-xs font-bold text-emerald-700">{{ $doc->invoice_number }}</span>
                                @endif
                                @if ($doc->hasQuotation())
                                    <span class="font-mono text-xs font-semibold text-brand-700">{{ $doc->quotation_number }}</span>
                                @endif
                                @if ($invoice)
                                    <x-ui.badge :variant="$invoice->paymentStatusBadgeVariant()" size="sm">
                                        {{ $invoice->paymentStatusLabel() }}
                                    </x-ui.badge>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="font-semibold text-sm text-navy-900">{{ $doc->customer_name }}</div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                <x-ui.badge :variant="$doc->customer_mode === 'existing' ? 'brand' : 'neutral'" size="sm">
                                    {{ $doc->customer_mode === 'existing' ? 'Existing' : 'Walk-in' }}
                                </x-ui.badge>
                                @if ($doc->customer?->customer_code)
                                    <span class="font-mono text-[11px] text-slate-500">{{ $doc->customer->customer_code }}</span>
                                @endif
                                @if ($doc->customer_phone)
                                    <span class="text-[11px] text-slate-500">{{ $doc->customer_phone }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="text-sm font-medium text-slate-900">{{ $doc->title }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                {{ $doc->materials->count() }} material(s) &middot; {{ $doc->expenses->count() }} charge(s)
                            </div>
                        </td>
                        <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                            {{ $doc->issued_at?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}
                        </td>
                        <td class="px-4 py-3.5 text-right font-mono text-sm font-bold text-navy-900 whitespace-nowrap">
                            {{ $currency }} {{ number_format((float) $doc->grand_total, 2) }}
                        </td>
                        <td class="px-4 py-3.5">
                            <div class="flex flex-wrap items-center justify-center gap-1.5">
                                @if ($doc->hasInvoice())
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('open-billing-pdf', {
                                            type: 'invoice',
                                            label: 'Invoice',
                                            number: '{{ $doc->invoice_number }}',
                                            preview_url: '{{ route('technician.billing.preview', ['document' => $doc, 'type' => 'invoice']) }}',
                                            download_url: '{{ route('technician.billing.download', ['document' => $doc, 'type' => 'invoice']) }}',
                                            can_edit: false,
                                            can_create_invoice: false
                                        })"
                                        class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 cursor-pointer"
                                    >
                                        <x-ui.icon name="file-text" class="w-3.5 h-3.5" />
                                        Invoice PDF
                                    </button>
                                @endif
                                @if ($doc->hasQuotation())
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('open-billing-pdf', {
                                            type: 'quotation',
                                            label: 'Quotation',
                                            number: '{{ $doc->quotation_number }}',
                                            preview_url: '{{ route('technician.billing.preview', ['document' => $doc, 'type' => 'quotation']) }}',
                                            download_url: '{{ route('technician.billing.download', ['document' => $doc, 'type' => 'quotation']) }}',
                                            can_edit: false,
                                            can_create_invoice: {{ $doc->hasInvoice() ? 'false' : 'true' }},
                                            create_invoice_url: '{{ route('technician.billing.generate', ['document' => $doc]) }}'
                                        })"
                                        class="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-2.5 py-1.5 text-[11px] font-semibold text-brand-700 hover:bg-brand-100 cursor-pointer"
                                    >
                                        <x-ui.icon name="file-text" class="w-3.5 h-3.5" />
                                        Quote PDF
                                    </button>
                                @endif
                                @if (! $doc->hasInvoice())
                                    <form method="POST" action="{{ route('technician.billing.generate', ['document' => $doc]) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="invoice">
                                        <button
                                            type="submit"
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700 cursor-pointer"
                                        >
                                            <x-ui.icon name="receipt" class="w-3.5 h-3.5" />
                                            Make Invoice
                                        </button>
                                    </form>
                                @endif
                                <a
                                    href="{{ route('technician.billing.edit', $doc) }}"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    <x-ui.icon name="pencil" class="w-3.5 h-3.5" />
                                    Edit
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach

                <x-slot:pagination>
                    {{ $documents->links() }}
                </x-slot:pagination>
            </x-ui.table>
        @endif
    </div>

    <x-ui.billing-pdf-modal :initial="session('billing_preview')" />
</x-layouts.app>
