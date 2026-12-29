<x-layouts.app
    :title="$customer->user->name.' — Customer Outstanding'"
    :subtitle="'Invoices, aging, payment collection, and outstanding balance for '.$customer->customer_code"
>
    @php
        $tz = config('app.timezone', 'Asia/Colombo');
        $routePrefix = $routePrefix ?? 'admin';
        $overallRemaining = isset($overallRemaining)
            ? round((float) $overallRemaining, 2)
            : round((float) ($summary['total_remaining_amount'] ?? 0), 2);
        $lastPayment = $lastPayment ?? null;
        $existingOutstanding = $existingOutstanding ?? [
            'amount' => round((float) ($customer->existing_outstanding_amount ?? 0), 2),
            'paid_amount' => round((float) ($customer->existing_outstanding_paid ?? 0), 2),
            'remaining_amount' => round((float) ($customer->existing_outstanding_remaining ?? 0), 2),
            'payment_status' => $customer->existingOutstandingStatus(),
            'payment_status_label' => $customer->existingOutstandingStatusLabel(),
            'payment_status_badge_variant' => $customer->existingOutstandingStatusBadgeVariant(),
            'last_paid_at' => $customer->existing_outstanding_last_paid_at,
        ];
        $lastPaymentInvoiceCount = count($lastPayment['invoice_numbers'] ?? []);
        $lastPaymentHelper = $lastPayment
            ? trim(
                ($lastPayment['paid_at']?->timezone($tz)->format('d M Y, h:i A') ?? '')
                .($lastPaymentInvoiceCount > 1 ? ' · '.$lastPaymentInvoiceCount.' invoices settled' : '')
            )
            : 'No payments recorded yet';
    @endphp

    <x-slot:headerActions>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button :href="route($routePrefix.'.customers.index')" variant="outline" size="sm" icon="arrow-left">
                Back to Customers
            </x-ui.button>
            <x-ui.button :href="route($routePrefix.'.customers.show', $customer)" variant="secondary" size="sm" icon="user">
                Customer Profile
            </x-ui.button>
        </div>
    </x-slot:headerActions>

    <div class="space-y-6">
        {{-- Top Filters: Age Range & Date Range --}}
        <x-ui.card title="Filter Invoices" subtitle="Filter by invoice age, issued date range, status, or invoice number">
            <form method="GET" action="{{ route($routePrefix.'.customers.outstanding', $customer) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                <x-ui.select
                    label="Age Filter"
                    name="age_range"
                    :options="[
                        '0_7' => '0–7 Days',
                        '8_30' => '8–30 Days',
                        '31_60' => '31–60 Days',
                        '61_90' => '61–90 Days',
                        '90_plus' => 'Over 90 Days',
                    ]"
                    :selected="$filters['age_range']"
                    placeholder="All Ages"
                />

                <x-ui.input label="From Date" name="date_from" type="date" :value="$filters['date_from']" />

                <x-ui.input label="To Date" name="date_to" type="date" :value="$filters['date_to']" />

                <x-ui.select
                    label="Payment Status"
                    name="payment_status"
                    :options="[
                        'unpaid' => 'Unpaid',
                        'partial' => 'Partial',
                        'paid' => 'Paid',
                    ]"
                    :selected="$filters['payment_status']"
                    placeholder="All Statuses"
                />

                <x-ui.input label="Invoice #" name="search" :value="$filters['search']" placeholder="Search invoice #..." />

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="primary" size="md" icon="filter" class="flex-1">Filter</x-ui.button>
                    <x-ui.button :href="route($routePrefix.'.customers.outstanding', $customer)" variant="outline" size="md">Reset</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-ui.stat-card
                label="Total Invoice Amount ({{ $summary['invoice_count'] }} invoice{{ $summary['invoice_count'] === 1 ? '' : 's' }})"
                :value="$currency.' '.number_format($summary['total_invoice_amount'], 2)"
                icon="receipt"
                tone="navy"
            />
            <x-ui.stat-card
                label="Total Paid Amount"
                :value="$currency.' '.number_format($summary['total_paid_amount'], 2)"
                icon="check-circle-2"
                tone="emerald"
            />
            <x-ui.stat-card
                label="Total Remaining Amount"
                :value="$currency.' '.number_format($summary['total_remaining_amount'], 2)"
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

        {{-- One-Time Auto-Settle (FIFO Oldest-to-Newest Set-Off) --}}
        @if ($overallRemaining > 0)
            <x-ui.card
                title="Auto-Settle Outstanding (Existing First, Then Oldest Invoices)"
                subtitle="Enter a one-time payment amount to settle Existing Outstanding first, then open invoices starting from the oldest to the newest."
            >
                <form
                    method="POST"
                    action="{{ route($routePrefix.'.customers.outstanding.settle', $customer) }}"
                    class="space-y-3"
                    x-data="{
                        amount: '{{ old('amount', '') }}',
                        maxOutstanding: {{ number_format($overallRemaining, 2, '.', '') }},
                        get parsed() {
                            const v = parseFloat(this.amount);
                            return Number.isNaN(v) ? 0 : v;
                        },
                        get errorMessage() {
                            if (this.amount === '' || this.amount === null) return '';
                            if (this.parsed <= 0) return 'Enter an amount greater than 0.';
                            if (this.parsed > this.maxOutstanding) return 'Cannot exceed total remaining amount (' + this.maxOutstanding.toFixed(2) + ').';
                            return '';
                        },
                        get canSubmit() {
                            return this.amount !== '' && this.parsed > 0 && this.errorMessage === '';
                        },
                        fillFull() {
                            this.amount = this.maxOutstanding.toFixed(2);
                        }
                    }"
                >
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                        <div class="md:col-span-3">
                            <label for="settle_amount" class="block text-xs font-semibold text-slate-700 mb-1">
                                One-Time Amount ({{ $currency }})
                            </label>
                            <input
                                id="settle_amount"
                                type="number"
                                name="amount"
                                step="0.01"
                                min="0.01"
                                max="{{ number_format($overallRemaining, 2, '.', '') }}"
                                x-model="amount"
                                placeholder="0.00"
                                required
                                class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-mono text-right text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                            />
                        </div>

                        <div class="md:col-span-5">
                            <label for="settle_notes" class="block text-xs font-semibold text-slate-700 mb-1">
                                Payment Reference / Notes (Optional)
                            </label>
                            <input
                                id="settle_notes"
                                type="text"
                                name="notes"
                                maxlength="255"
                                value="{{ old('notes', '') }}"
                                placeholder="Reference / payment note (optional)"
                                class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                            />
                        </div>

                        <div class="md:col-span-4 flex flex-wrap sm:flex-nowrap items-center gap-2">
                            <button
                                type="button"
                                x-on:click="fillFull()"
                                class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 whitespace-nowrap cursor-pointer"
                            >
                                Full Balance
                            </button>
                            <button
                                type="submit"
                                :disabled="!canSubmit"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap cursor-pointer"
                            >
                                <x-ui.icon name="check-circle-2" class="w-4 h-4" />
                                Auto-Settle Invoices
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <p class="text-slate-500">
                            Settles Existing Outstanding first, then open invoices oldest to newest (Total Due: <span class="font-mono font-semibold text-slate-700">{{ $currency }} {{ number_format($overallRemaining, 2) }}</span>), regardless of active list filters.
                        </p>
                        <p x-show="errorMessage !== ''" x-cloak class="font-medium text-rose-600" x-text="errorMessage"></p>
                    </div>
                    @error('settle_amount')
                        <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </form>
            </x-ui.card>
        @endif

        {{-- Invoice List Table --}}
        @if ($invoices->isEmpty())
            <x-ui.empty-state
                icon="receipt"
                title="No Invoices Found"
                description="No invoices match the selected filters for this customer."
            />
        @else
            <x-ui.table title="Customer Invoices" subtitle="{{ $invoices->total() }} invoice(s) found">
                <x-slot:head>
                    <tr>
                        <th class="px-4 py-3">Invoice #</th>
                        <th class="px-4 py-3">Issued Date &amp; Time</th>
                        <th class="px-4 py-3">Age</th>
                        <th class="px-4 py-3 text-right">Invoice Amount</th>
                        <th class="px-4 py-3 text-right">Paid Amount</th>
                        <th class="px-4 py-3 text-right">Remaining Amount</th>
                        <th class="px-4 py-3">Pay Amount (Full / Partial)</th>
                        <th class="px-4 py-3 text-center">Preview</th>
                    </tr>
                </x-slot:head>

                @foreach ($invoices as $invoice)
                    @php
                        $invoiceAmount = round((float) $invoice->invoice_amount, 2);
                        $paidAmount = round((float) $invoice->paid_amount, 2);
                        $remainingAmount = round((float) $invoice->remaining_amount, 2);
                        $maxPayable = min($invoiceAmount, $remainingAmount);
                        $errorKey = "payment_{$invoice->id}";
                    @endphp
                    <tr class="hover:bg-slate-50/80 align-top">
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-bold text-brand-700">{{ $invoice->invoice_number }}</span>
                                <x-ui.badge :variant="$invoice->paymentStatusBadgeVariant()" size="sm">
                                    {{ $invoice->paymentStatusLabel() }}
                                </x-ui.badge>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-1 space-x-2">
                                @if ($invoice->serviceReport)
                                    @if ($routePrefix === 'admin')
                                        <a href="{{ route('admin.reports.show', $invoice->serviceReport) }}" class="hover:text-brand-600 hover:underline font-mono">
                                            {{ $invoice->serviceReport->report_number }}
                                        </a>
                                    @elseif ($invoice->service_visit_id && auth()->user()?->technicianProfile && (int) $invoice->serviceVisit?->technician_id === (int) auth()->user()->technicianProfile->id)
                                        <a href="{{ route('technician.visits.show', $invoice->service_visit_id) }}" class="hover:text-brand-600 hover:underline font-mono">
                                            {{ $invoice->serviceReport->report_number }}
                                        </a>
                                    @else
                                        <span class="font-mono">{{ $invoice->serviceReport->report_number }}</span>
                                    @endif
                                @endif
                                @if ($invoice->complaint)
                                    @if ($routePrefix === 'admin')
                                        <a href="{{ route('admin.complaints.show', $invoice->complaint) }}" class="hover:text-brand-600 hover:underline font-mono">
                                            {{ $invoice->complaint->complaint_number }}
                                        </a>
                                    @else
                                        <span class="font-mono">{{ $invoice->complaint->complaint_number }}</span>
                                    @endif
                                @endif
                                @if ($invoice->direct_billing_document_id && ! $invoice->serviceReport && ! $invoice->complaint)
                                    <span class="inline-flex items-center rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-semibold text-brand-700">
                                        Direct Sale / Billing
                                    </span>
                                    @if ($invoice->directBillingDocument?->title)
                                        <span>{{ $invoice->directBillingDocument->title }}</span>
                                    @endif
                                @endif
                            </div>
                        </td>

                        <td class="px-4 py-3.5 text-xs text-slate-700 whitespace-nowrap">
                            {{ $invoice->issued_at?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}
                        </td>

                        <td class="px-4 py-3.5 whitespace-nowrap">
                            <x-ui.badge :variant="$invoice->ageBadgeVariant()" size="sm">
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

                        <td class="px-4 py-3.5 min-w-[230px]">
                            @if ($remainingAmount > 0)
                                <form
                                    method="POST"
                                    action="{{ route($routePrefix.'.customers.invoices.pay', ['customer' => $customer, 'invoice' => $invoice]) }}"
                                    class="space-y-1.5"
                                    x-data="{
                                        amount: '',
                                        invoiceMax: {{ number_format($invoiceAmount, 2, '.', '') }},
                                        remainingMax: {{ number_format($remainingAmount, 2, '.', '') }},
                                        get maxAllowed() {
                                            return Math.min(this.invoiceMax, this.remainingMax);
                                        },
                                        get parsed() {
                                            const v = parseFloat(this.amount);
                                            return Number.isNaN(v) ? 0 : v;
                                        },
                                        get errorMessage() {
                                            if (this.amount === '' || this.amount === null) return '';
                                            if (this.parsed <= 0) return 'Enter an amount greater than 0.';
                                            if (this.parsed > this.invoiceMax) return 'Cannot exceed invoice amount (' + this.invoiceMax.toFixed(2) + ').';
                                            if (this.parsed > this.remainingMax) return 'Cannot exceed remaining amount (' + this.remainingMax.toFixed(2) + ').';
                                            return '';
                                        },
                                        get canSubmit() {
                                            return this.amount !== '' && this.parsed > 0 && this.errorMessage === '';
                                        },
                                        fillFull() {
                                            this.amount = this.maxAllowed.toFixed(2);
                                        }
                                    }"
                                >
                                    @csrf
                                    <div class="flex items-center gap-1.5">
                                        <input
                                            type="number"
                                            name="amount"
                                            step="0.01"
                                            min="0.01"
                                            max="{{ number_format($maxPayable, 2, '.', '') }}"
                                            x-model="amount"
                                            placeholder="0.00"
                                            required
                                            class="block w-28 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-mono text-right text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                                        />
                                        <button
                                            type="button"
                                            x-on:click="fillFull()"
                                            class="rounded-lg border border-slate-300 bg-slate-50 px-2 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                                            title="Prefill full remaining amount"
                                        >
                                            Full
                                        </button>
                                        <button
                                            type="submit"
                                            :disabled="!canSubmit"
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                                        >
                                            Pay
                                        </button>
                                    </div>
                                    <p x-show="errorMessage !== ''" x-cloak class="text-[11px] font-medium text-rose-600" x-text="errorMessage"></p>
                                    @error($errorKey)
                                        <p class="text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                    @enderror
                                    @if ($invoice->payments->isNotEmpty())
                                        <p class="text-[10px] text-slate-500">
                                            {{ $invoice->payments->count() }} payment(s) · Last: {{ $invoice->last_paid_at?->timezone($tz)->format('d M Y, h:i A') }}
                                        </p>
                                    @endif
                                </form>
                            @else
                                <div class="space-y-1">
                                    <x-ui.badge variant="success" size="sm" dot>Paid in Full</x-ui.badge>
                                    @if ($invoice->last_paid_at)
                                        <p class="text-[10px] text-slate-500">
                                            {{ $invoice->last_paid_at->timezone($tz)->format('d M Y, h:i A') }}
                                        </p>
                                    @endif
                                </div>
                            @endif
                        </td>

                        <td class="px-4 py-3.5 text-center">
                            @if ($invoice->service_report_id || $invoice->direct_billing_document_id)
                                @php
                                    if ($invoice->direct_billing_document_id) {
                                        $invoicePreviewUrl = route($routePrefix.'.customers.invoices.preview', ['customer' => $customer, 'invoice' => $invoice]);
                                        $invoiceDownloadUrl = route($routePrefix.'.customers.invoices.download', ['customer' => $customer, 'invoice' => $invoice]);
                                    } else {
                                        $invoicePreviewUrl = $routePrefix === 'admin'
                                            ? route('admin.reports.billing-document.preview', ['report' => $invoice->service_report_id, 'type' => 'invoice'])
                                            : route('technician.customers.invoices.preview', ['customer' => $customer, 'invoice' => $invoice]);
                                        $invoiceDownloadUrl = $routePrefix === 'admin'
                                            ? route('admin.reports.billing-document.download', ['report' => $invoice->service_report_id, 'type' => 'invoice'])
                                            : route('technician.customers.invoices.download', ['customer' => $customer, 'invoice' => $invoice]);
                                    }
                                @endphp
                                <button
                                    type="button"
                                    x-on:click="$dispatch('open-billing-pdf', { type: 'invoice', label: 'Invoice', number: '{{ $invoice->invoice_number }}', preview_url: '{{ $invoicePreviewUrl }}', download_url: '{{ $invoiceDownloadUrl }}' })"
                                    class="inline-flex items-center justify-center rounded-lg border border-brand-200 bg-brand-50 p-2 text-brand-700 hover:bg-brand-100 transition-colors cursor-pointer"
                                    title="Preview Invoice {{ $invoice->invoice_number }}"
                                    aria-label="Preview Invoice {{ $invoice->invoice_number }}"
                                >
                                    <x-ui.icon name="file-text" class="w-4 h-4" />
                                </button>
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

        {{-- Existing Outstanding (Opening Balance) — Displayed at Bottom of Invoice List --}}
        @if (($existingOutstanding['amount'] ?? 0) > 0)
            @php
                $existingAmount = round((float) $existingOutstanding['amount'], 2);
                $existingPaid = round((float) $existingOutstanding['paid_amount'], 2);
                $existingRemaining = round((float) $existingOutstanding['remaining_amount'], 2);
                $existingMaxPayable = min($existingAmount, $existingRemaining);
            @endphp
            <x-ui.card
                title="Existing Outstanding (Opening Balance)"
                subtitle="Carried-forward balance entered on customer profile — settled first during one-time Auto-Settle"
            >
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-sm text-navy-900">Existing Outstanding</span>
                            <x-ui.badge :variant="$existingOutstanding['payment_status_badge_variant']" size="sm">
                                {{ $existingOutstanding['payment_status_label'] }}
                            </x-ui.badge>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                                <p class="text-slate-500">Existing Amount</p>
                                <p class="font-mono font-semibold text-navy-900 mt-0.5">{{ $currency }} {{ number_format($existingAmount, 2) }}</p>
                            </div>
                            <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3 py-2">
                                <p class="text-emerald-700">Paid Amount</p>
                                <p class="font-mono font-semibold text-emerald-700 mt-0.5">{{ $currency }} {{ number_format($existingPaid, 2) }}</p>
                            </div>
                            <div class="rounded-lg border {{ $existingRemaining > 0 ? 'border-amber-200 bg-amber-50/70' : 'border-emerald-200 bg-emerald-50/70' }} px-3 py-2">
                                <p class="{{ $existingRemaining > 0 ? 'text-amber-700' : 'text-emerald-700' }}">Remaining Amount</p>
                                <p class="font-mono font-bold {{ $existingRemaining > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-0.5">{{ $currency }} {{ number_format($existingRemaining, 2) }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="min-w-[260px]">
                        @if ($existingRemaining > 0)
                            <form
                                method="POST"
                                action="{{ route($routePrefix.'.customers.existing-outstanding.pay', $customer) }}"
                                class="space-y-1.5"
                                x-data="{
                                    amount: '',
                                    existingMax: {{ number_format($existingAmount, 2, '.', '') }},
                                    remainingMax: {{ number_format($existingRemaining, 2, '.', '') }},
                                    get maxAllowed() {
                                        return Math.min(this.existingMax, this.remainingMax);
                                    },
                                    get parsed() {
                                        const v = parseFloat(this.amount);
                                        return Number.isNaN(v) ? 0 : v;
                                    },
                                    get errorMessage() {
                                        if (this.amount === '' || this.amount === null) return '';
                                        if (this.parsed <= 0) return 'Enter an amount greater than 0.';
                                        if (this.parsed > this.existingMax) return 'Cannot exceed existing outstanding amount (' + this.existingMax.toFixed(2) + ').';
                                        if (this.parsed > this.remainingMax) return 'Cannot exceed remaining amount (' + this.remainingMax.toFixed(2) + ').';
                                        return '';
                                    },
                                    get canSubmit() {
                                        return this.amount !== '' && this.parsed > 0 && this.errorMessage === '';
                                    },
                                    fillFull() {
                                        this.amount = this.maxAllowed.toFixed(2);
                                    }
                                }"
                            >
                                @csrf
                                <label for="existing_pay_amount" class="block text-xs font-semibold text-slate-700">Pay Amount (Full / Partial)</label>
                                <div class="flex items-center gap-1.5">
                                    <input
                                        id="existing_pay_amount"
                                        type="number"
                                        name="amount"
                                        step="0.01"
                                        min="0.01"
                                        max="{{ number_format($existingMaxPayable, 2, '.', '') }}"
                                        x-model="amount"
                                        placeholder="0.00"
                                        required
                                        class="block w-32 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-mono text-right text-slate-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                                    />
                                    <button
                                        type="button"
                                        x-on:click="fillFull()"
                                        class="rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                                    >
                                        Full
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="!canSubmit"
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                                    >
                                        Pay
                                    </button>
                                </div>
                                <p x-show="errorMessage !== ''" x-cloak class="text-[11px] font-medium text-rose-600" x-text="errorMessage"></p>
                                @error('payment_existing')
                                    <p class="text-[11px] font-medium text-rose-600">{{ $message }}</p>
                                @enderror
                                @if ($existingOutstanding['last_paid_at'])
                                    <p class="text-[10px] text-slate-500">
                                        Last paid: {{ $existingOutstanding['last_paid_at']->timezone($tz)->format('d M Y, h:i A') }}
                                    </p>
                                @endif
                            </form>
                        @else
                            <div class="space-y-1 lg:text-right">
                                <x-ui.badge variant="success" size="sm" dot>Paid in Full</x-ui.badge>
                                @if ($existingOutstanding['last_paid_at'])
                                    <p class="text-[10px] text-slate-500">
                                        {{ $existingOutstanding['last_paid_at']->timezone($tz)->format('d M Y, h:i A') }}
                                    </p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </x-ui.card>
        @endif
    </div>

    <x-ui.billing-pdf-modal />
</x-layouts.app>
