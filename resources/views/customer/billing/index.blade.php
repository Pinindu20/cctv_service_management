<x-layouts.app title="Billing" subtitle="View your invoices, quotations, payment history, and remaining balance">
    @php
        $tz = config('app.timezone', 'Asia/Colombo');
        $currency = $header['currency'] ?: 'LKR';
        $existingOutstanding = $header['existing_outstanding'];
        $lastPayment = $header['last_payment'];
        $hasExistingOutstanding = (float) ($existingOutstanding['amount'] ?? 0) > 0;
        $lastPaymentInvoiceCount = count($lastPayment['invoice_numbers'] ?? []);
        $lastPaymentRefs = $lastPayment
            ? implode(', ', array_slice($lastPayment['invoice_numbers'] ?? [], 0, 2))
            : '';
        if ($lastPayment && $lastPaymentInvoiceCount > 2) {
            $lastPaymentRefs .= ' +'.($lastPaymentInvoiceCount - 2).' more';
        }
        $lastPaymentHelper = $lastPayment
            ? trim(
                ($lastPayment['paid_at']?->timezone($tz)->format('d M Y, h:i A') ?? '')
                .($lastPaymentRefs !== '' ? ' · '.$lastPaymentRefs : '')
            )
            : 'No payments recorded yet';
        $invoiceHelper = $header['invoice_count'].' invoice'.($header['invoice_count'] === 1 ? '' : 's')
            .($hasExistingOutstanding ? ' + opening balance' : '');
        $paidHelper = $header['payment_count'].' payment'.($header['payment_count'] === 1 ? '' : 's').' recorded';
        $remainingHelper = $header['total_remaining_amount'] <= 0 ? 'All settled' : 'Balance due';
    @endphp

    <div
        class="space-y-6"
        x-data="{
            activeTab: @js($activeTab),
            switchTab(tab) {
                this.activeTab = tab;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.replaceState({}, '', url.toString());
            },
        }"
    >
        {{-- Header Summary Details --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-ui.stat-card
                label="Total Invoice Amount"
                :value="$currency.' '.number_format((float) $header['total_invoice_amount'], 2)"
                :helper="$invoiceHelper"
                icon="receipt"
                tone="navy"
            />
            <x-ui.stat-card
                label="Total Paid Amount"
                :value="$currency.' '.number_format((float) $header['total_paid_amount'], 2)"
                :helper="$paidHelper"
                icon="check-circle-2"
                tone="emerald"
            />
            <x-ui.stat-card
                label="Total Remaining Amount"
                :value="$currency.' '.number_format((float) $header['total_remaining_amount'], 2)"
                :helper="$remainingHelper"
                icon="clock-alert"
                tone="amber"
            />
            <x-ui.stat-card
                label="Most Recent Payment"
                :value="$currency.' '.number_format($lastPayment ? (float) $lastPayment['amount'] : 0.0, 2)"
                :helper="$lastPaymentHelper"
                icon="banknote"
                tone="brand"
            />
        </div>

        {{-- Section Tabs --}}
        <div class="bg-white rounded-xl border border-slate-200/80 p-1.5 shadow-2xs inline-flex flex-wrap gap-1 w-full sm:w-auto">
            <button
                type="button"
                x-on:click="switchTab('invoices')"
                :class="activeTab === 'invoices'
                    ? 'bg-brand-600 text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-navy-900'"
                class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold transition-colors cursor-pointer whitespace-nowrap"
            >
                <x-ui.icon name="receipt" class="w-4 h-4" />
                <span>Invoices</span>
                <span
                    :class="activeTab === 'invoices' ? 'bg-white/20 text-white' : 'bg-slate-200/80 text-slate-700'"
                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                >{{ $header['invoice_count'] }}</span>
            </button>

            <button
                type="button"
                x-on:click="switchTab('quotations')"
                :class="activeTab === 'quotations'
                    ? 'bg-brand-600 text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-navy-900'"
                class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold transition-colors cursor-pointer whitespace-nowrap"
            >
                <x-ui.icon name="file-text" class="w-4 h-4" />
                <span>Quotations</span>
                <span
                    :class="activeTab === 'quotations' ? 'bg-white/20 text-white' : 'bg-slate-200/80 text-slate-700'"
                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                >{{ $header['quotation_count'] }}</span>
            </button>

            <button
                type="button"
                x-on:click="switchTab('payments')"
                :class="activeTab === 'payments'
                    ? 'bg-brand-600 text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-navy-900'"
                class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold transition-colors cursor-pointer whitespace-nowrap"
            >
                <x-ui.icon name="wallet" class="w-4 h-4" />
                <span>Existing Payments</span>
                <span
                    :class="activeTab === 'payments' ? 'bg-white/20 text-white' : 'bg-slate-200/80 text-slate-700'"
                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                >{{ $header['payment_count'] }}</span>
            </button>
        </div>

        {{-- Invoices Section --}}
        <section x-show="activeTab === 'invoices'" x-cloak class="space-y-4">
            <x-ui.card title="Filter Invoices" subtitle="Filter by payment status, invoice age, or invoice number">
                <form method="GET" action="{{ route('customer.billing.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                    <input type="hidden" name="tab" value="invoices">
                    <x-ui.select
                        label="Payment Status"
                        name="invoice_status"
                        :options="[
                            'unpaid' => 'Unpaid',
                            'partial' => 'Partial',
                            'paid' => 'Paid',
                        ]"
                        :selected="$invoiceFilters['payment_status']"
                        placeholder="All Statuses"
                    />
                    <x-ui.select
                        label="Age Filter"
                        name="invoice_age_range"
                        :options="[
                            '0_7' => '0–7 Days',
                            '8_30' => '8–30 Days',
                            '31_60' => '31–60 Days',
                            '61_90' => '61–90 Days',
                            '90_plus' => 'Over 90 Days',
                        ]"
                        :selected="$invoiceFilters['age_range']"
                        placeholder="All Ages"
                    />
                    <x-ui.input label="Invoice #" name="invoice_search" :value="$invoiceFilters['search']" placeholder="Search invoice #..." />
                    <div class="flex items-center gap-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                        <x-ui.button :href="route('customer.billing.index', ['tab' => 'invoices'])" variant="outline" size="md">Reset</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($invoices->isEmpty())
                <x-ui.empty-state
                    icon="receipt"
                    title="No Invoices Found"
                    description="No invoices match your current filters yet."
                />
            @else
                <x-ui.table title="Invoices" subtitle="{{ $invoices->total() }} invoice(s)">
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3">Invoice #</th>
                            <th class="px-4 py-3">Issued Date &amp; Time</th>
                            <th class="px-4 py-3">Age</th>
                            <th class="px-4 py-3 text-right">Invoice Amount</th>
                            <th class="px-4 py-3 text-right">Paid Amount</th>
                            <th class="px-4 py-3 text-right">Remaining Amount</th>
                            <th class="px-4 py-3 text-right">Document</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($invoices as $invoice)
                        @php
                            $invoiceAmount = round((float) $invoice->invoice_amount, 2);
                            $paidAmount = round((float) $invoice->paid_amount, 2);
                            $remainingAmount = round((float) $invoice->remaining_amount, 2);
                            $worksiteName = $invoice->complaint?->worksite?->site_name
                                ?? $invoice->serviceReport?->serviceVisit?->worksite?->site_name
                                ?? $invoice->directBillingDocument?->worksite?->site_name;
                            $hasPdf = (bool) ($invoice->service_report_id || $invoice->direct_billing_document_id);
                            $previewPayload = $hasPdf ? [
                                'type' => 'invoice',
                                'label' => 'Invoice',
                                'number' => (string) $invoice->invoice_number,
                                'preview_url' => route('customer.billing.invoices.preview', $invoice),
                                'download_url' => route('customer.billing.invoices.download', $invoice),
                            ] : null;
                        @endphp
                        <tr class="hover:bg-slate-50/80 align-top">
                            <td class="px-4 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-brand-700">{{ $invoice->invoice_number }}</span>
                                    <x-ui.badge :variant="$invoice->paymentStatusBadgeVariant()">
                                        {{ $invoice->paymentStatusLabel() }}
                                    </x-ui.badge>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    @if ($invoice->complaint)
                                        <a href="{{ route('customer.complaints.show', $invoice->complaint) }}" class="font-mono hover:text-brand-600 hover:underline">
                                            {{ $invoice->complaint->complaint_number }}
                                        </a>
                                    @endif
                                    @if ($invoice->serviceReport)
                                        <span class="font-mono">{{ $invoice->serviceReport->report_number }}</span>
                                    @endif
                                    @if ($invoice->direct_billing_document_id && ! $invoice->serviceReport && ! $invoice->complaint)
                                        <span class="inline-flex items-center rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-semibold text-brand-700">Direct Billing</span>
                                        @if ($invoice->directBillingDocument?->title)
                                            <span>{{ $invoice->directBillingDocument->title }}</span>
                                        @endif
                                    @endif
                                    @if ($worksiteName)
                                        <span>· {{ $worksiteName }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-700 whitespace-nowrap">
                                {{ $invoice->issued_at?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}
                            </td>

                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <x-ui.badge :variant="$invoice->ageBadgeVariant()">
                                    {{ $invoice->ageLabel() }}
                                </x-ui.badge>
                            </td>

                            <td class="px-4 py-3.5 text-right font-mono text-xs font-semibold text-navy-900 whitespace-nowrap">
                                {{ $currency }} {{ number_format($invoiceAmount, 2) }}
                            </td>

                            <td class="px-4 py-3.5 text-right font-mono text-xs font-semibold text-emerald-700 whitespace-nowrap">
                                {{ $currency }} {{ number_format($paidAmount, 2) }}
                            </td>

                            <td class="px-4 py-3.5 text-right font-mono text-xs font-bold {{ $remainingAmount > 0 ? 'text-amber-700' : 'text-emerald-700' }} whitespace-nowrap">
                                {{ $currency }} {{ number_format($remainingAmount, 2) }}
                            </td>

                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                @if ($previewPayload)
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            x-on:click="$dispatch('open-billing-pdf', @js($previewPayload))"
                                            class="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-2.5 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition-colors cursor-pointer"
                                        >
                                            <x-ui.icon name="eye" class="w-3.5 h-3.5" />
                                            <span>Preview</span>
                                        </button>
                                        <a
                                            href="{{ route('customer.billing.invoices.download', $invoice) }}"
                                            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white p-1.5 text-slate-700 hover:bg-slate-50 transition-colors"
                                            title="Download Invoice {{ $invoice->invoice_number }}"
                                        >
                                            <x-ui.icon name="download" class="w-3.5 h-3.5" />
                                        </a>
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach

                    <x-slot:pagination>
                        {{ $invoices->links() }}
                    </x-slot:pagination>
                </x-ui.table>
            @endif
        </section>

        {{-- Quotations Section --}}
        <section x-show="activeTab === 'quotations'" x-cloak class="space-y-4">
            <x-ui.card title="Filter Quotations" subtitle="Filter issued quotations by status, number, or worksite">
                <form method="GET" action="{{ route('customer.billing.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <input type="hidden" name="tab" value="quotations">
                    <x-ui.select
                        label="Status"
                        name="quotation_status"
                        :options="[
                            'quoted' => 'Quotation Issued',
                            'invoiced' => 'Invoiced',
                        ]"
                        :selected="$quotationFilters['status']"
                        placeholder="All Statuses"
                    />
                    <x-ui.input label="Search" name="quotation_search" :value="$quotationFilters['search']" placeholder="Quotation #, title, worksite..." />
                    <div class="flex items-center gap-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                        <x-ui.button :href="route('customer.billing.index', ['tab' => 'quotations'])" variant="outline" size="md">Reset</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($quotations->isEmpty())
                <x-ui.empty-state
                    icon="file-text"
                    title="No Quotations Found"
                    description="Quotations issued for your service reports or direct requests will appear here."
                />
            @else
                <x-ui.table title="Quotations" subtitle="{{ $quotations->count() }} quotation(s)">
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3">Quotation #</th>
                            <th class="px-4 py-3">Issued Date &amp; Time</th>
                            <th class="px-4 py-3 text-right">Total Amount</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Document</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($quotations as $quotation)
                        @php
                            $previewUrl = $quotation['source'] === 'direct_billing'
                                ? route('customer.billing.quotations.direct.preview', $quotation['id'])
                                : route('customer.billing.quotations.service-report.preview', $quotation['id']);
                            $downloadUrl = $quotation['source'] === 'direct_billing'
                                ? route('customer.billing.quotations.direct.download', $quotation['id'])
                                : route('customer.billing.quotations.service-report.download', $quotation['id']);
                            $previewPayload = [
                                'type' => 'quotation',
                                'label' => 'Quotation',
                                'number' => (string) $quotation['quotation_number'],
                                'preview_url' => $previewUrl,
                                'download_url' => $downloadUrl,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/80 align-top">
                            <td class="px-4 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-brand-700">{{ $quotation['quotation_number'] }}</span>
                                    <x-ui.badge :variant="$quotation['source'] === 'direct_billing' ? 'info' : 'neutral'">
                                        {{ $quotation['source_label'] }}
                                    </x-ui.badge>
                                </div>
                                <p class="text-xs font-medium text-navy-900 mt-1">{{ $quotation['title'] }}</p>
                                <div class="text-[11px] text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    @if ($quotation['complaint_id'] && $quotation['complaint_number'])
                                        <a href="{{ route('customer.complaints.show', $quotation['complaint_id']) }}" class="font-mono hover:text-brand-600 hover:underline">
                                            {{ $quotation['complaint_number'] }}
                                        </a>
                                    @endif
                                    @if ($quotation['report_number'])
                                        <span class="font-mono">{{ $quotation['report_number'] }}</span>
                                    @endif
                                    @if ($quotation['worksite_name'])
                                        <span>· {{ $quotation['worksite_name'] }}</span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-700 whitespace-nowrap">
                                {{ $quotation['issued_at']?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}
                            </td>

                            <td class="px-4 py-3.5 text-right font-mono text-xs font-semibold text-navy-900 whitespace-nowrap">
                                {{ $currency }} {{ number_format((float) $quotation['total_amount'], 2) }}
                            </td>

                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="space-y-1">
                                    <x-ui.badge :variant="$quotation['has_invoice'] ? 'success' : 'primary'" dot>
                                        {{ $quotation['status_label'] }}
                                    </x-ui.badge>
                                    @if ($quotation['invoice_number'])
                                        <p class="font-mono text-[11px] text-slate-500">{{ $quotation['invoice_number'] }}</p>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        x-on:click="$dispatch('open-billing-pdf', @js($previewPayload))"
                                        class="inline-flex items-center gap-1 rounded-lg border border-brand-200 bg-brand-50 px-2.5 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100 transition-colors cursor-pointer"
                                    >
                                        <x-ui.icon name="eye" class="w-3.5 h-3.5" />
                                        <span>Preview</span>
                                    </button>
                                    <a
                                        href="{{ $downloadUrl }}"
                                        class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white p-1.5 text-slate-700 hover:bg-slate-50 transition-colors"
                                        title="Download Quotation {{ $quotation['quotation_number'] }}"
                                    >
                                        <x-ui.icon name="download" class="w-3.5 h-3.5" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>

        {{-- Existing Payments Section --}}
        <section x-show="activeTab === 'payments'" x-cloak class="space-y-4">
            @if ($hasExistingOutstanding)
                <x-ui.card title="Existing Outstanding (Opening Balance)" subtitle="Carried-forward balance recorded on your customer account">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            <p class="text-slate-500">Opening Balance</p>
                            <p class="font-mono font-semibold text-navy-900 mt-0.5 text-sm">{{ $currency }} {{ number_format((float) $existingOutstanding['amount'], 2) }}</p>
                        </div>
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5">
                            <p class="text-emerald-700">Paid Amount</p>
                            <p class="font-mono font-semibold text-emerald-700 mt-0.5 text-sm">{{ $currency }} {{ number_format((float) $existingOutstanding['paid_amount'], 2) }}</p>
                        </div>
                        <div class="rounded-lg border {{ (float) $existingOutstanding['remaining_amount'] > 0 ? 'border-amber-200 bg-amber-50/70' : 'border-emerald-200 bg-emerald-50/70' }} px-3.5 py-2.5">
                            <p class="{{ (float) $existingOutstanding['remaining_amount'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">Remaining Amount</p>
                            <p class="font-mono font-bold {{ (float) $existingOutstanding['remaining_amount'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-0.5 text-sm">{{ $currency }} {{ number_format((float) $existingOutstanding['remaining_amount'], 2) }}</p>
                        </div>
                        <div class="rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 flex flex-col justify-between">
                            <p class="text-slate-500">Status</p>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <x-ui.badge :variant="$existingOutstanding['payment_status_badge_variant']" dot>
                                    {{ $existingOutstanding['payment_status_label'] }}
                                </x-ui.badge>
                                @if ($existingOutstanding['last_paid_at'])
                                    <span class="text-[11px] text-slate-500">{{ $existingOutstanding['last_paid_at']->timezone($tz)->format('d M Y') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card title="Filter Payments" subtitle="Filter recorded payments by type, invoice number, or reference note">
                <form method="GET" action="{{ route('customer.billing.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <input type="hidden" name="tab" value="payments">
                    <x-ui.select
                        label="Payment Type"
                        name="payment_type"
                        :options="[
                            'invoice' => 'Invoice Payments',
                            'existing_outstanding' => 'Existing Outstanding Payments',
                        ]"
                        :selected="$paymentFilters['payment_type']"
                        placeholder="All Payments"
                    />
                    <x-ui.input label="Search" name="payment_search" :value="$paymentFilters['search']" placeholder="Invoice #, notes, reference..." />
                    <div class="flex items-center gap-2">
                        <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                        <x-ui.button :href="route('customer.billing.index', ['tab' => 'payments'])" variant="outline" size="md">Reset</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($payments->isEmpty())
                <x-ui.empty-state
                    icon="wallet"
                    title="No Payments Recorded"
                    description="Payments applied to your invoices or opening balance will appear here."
                />
            @else
                <x-ui.table title="Existing Payments" subtitle="{{ $payments->total() }} payment record(s)">
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3">Paid Date &amp; Time</th>
                            <th class="px-4 py-3">Applied To</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-4 py-3">Reference / Notes</th>
                            <th class="px-4 py-3">Recorded By</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($payments as $payment)
                        @php
                            $isOpeningBalance = $payment->customer_invoice_id === null;
                        @endphp
                        <tr class="hover:bg-slate-50/80 align-top">
                            <td class="px-4 py-3.5 text-xs text-slate-700 whitespace-nowrap">
                                {{ $payment->paid_at?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}
                            </td>

                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($isOpeningBalance)
                                        <x-ui.badge variant="warning">Existing Outstanding</x-ui.badge>
                                    @else
                                        <span class="font-mono text-xs font-bold text-brand-700">{{ $payment->invoice?->invoice_number ?? 'Invoice' }}</span>
                                    @endif

                                    @if ($payment->settlement_batch_id)
                                        <x-ui.badge variant="info">Auto-Settle</x-ui.badge>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3.5 text-right font-mono text-xs font-bold text-emerald-700 whitespace-nowrap">
                                {{ $currency }} {{ number_format((float) $payment->amount, 2) }}
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-600">
                                {{ $payment->notes ?: '—' }}
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                                {{ $payment->recordedBy?->name ?? 'System' }}
                            </td>
                        </tr>
                    @endforeach

                    <x-slot:pagination>
                        {{ $payments->links() }}
                    </x-slot:pagination>
                </x-ui.table>
            @endif
        </section>
    </div>

    <x-ui.billing-pdf-modal />
</x-layouts.app>
