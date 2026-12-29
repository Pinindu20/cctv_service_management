<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentNumber }} — {{ $documentLabel }}</title>
    <style>
        @page {
            margin: 18px 22px;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #1e293b;
            line-height: 1.42;
            margin: 0;
            padding: 4px 6px;
            background-color: #ffffff;
        }
        .header {
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 12px;
            margin-bottom: 14px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: top;
        }
        .company-logo {
            height: 58px;
            width: auto;
            max-width: 78px;
            display: block;
            border-radius: 4px;
        }
        .company-name {
            font-size: 16.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px;
            letter-spacing: 0.2px;
        }
        .company-tagline {
            font-size: 9.5px;
            font-weight: bold;
            color: #0b7a67;
            margin: 0 0 6px;
        }
        .company-meta {
            font-size: 8.5px;
            color: #475569;
            margin: 1.5px 0;
        }
        .doc-box {
            text-align: right;
            white-space: nowrap;
        }
        .doc-type {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 0.8px;
            color: #0b7a67;
            margin: 0 0 2px;
        }
        .doc-number {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 6px;
        }
        .doc-meta-strong {
            font-size: 8.5px;
            font-weight: bold;
            color: #1e293b;
            margin: 1.5px 0;
        }
        .doc-meta {
            font-size: 8.5px;
            color: #475569;
            margin: 1.5px 0;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-grid td {
            vertical-align: top;
            padding: 0;
        }
        .eyebrow {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #0b7a67;
            margin: 0 0 4px;
        }
        .eyebrow .sep {
            color: #94a3b8;
            font-weight: normal;
            margin: 0 3px;
        }
        .meta-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px;
        }
        .meta-title .sep {
            color: #94a3b8;
            font-weight: normal;
            margin: 0 4px;
        }
        .meta-line {
            font-size: 8.8px;
            color: #475569;
            margin: 1.5px 0;
        }
        .meta-line .sep {
            color: #94a3b8;
            margin: 0 3px;
        }
        .meta-line strong {
            color: #1e293b;
        }
        .section-bar {
            width: 100%;
            border-collapse: collapse;
            margin: 4px 0 6px;
        }
        .section-bar td {
            vertical-align: bottom;
            padding: 0;
        }
        .section-heading {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin: 14px 0 6px;
        }
        .section-bar .section-heading {
            margin: 0;
        }
        .currency-note {
            font-size: 8.5px;
            font-weight: bold;
            color: #475569;
            text-align: right;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table thead th {
            background-color: #0f2138;
            color: #ffffff;
            font-size: 8.5px;
            font-weight: bold;
            text-align: left;
            padding: 7px 9px;
            border: none;
        }
        .data-table tbody td {
            padding: 7px 9px;
            font-size: 9px;
            color: #1e293b;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        .data-table tbody tr.row-alt td {
            background-color: #f8fafc;
        }
        .item-note {
            display: block;
            font-size: 8px;
            color: #64748b;
            margin-top: 1px;
        }
        .muted {
            color: #64748b;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .summary-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .summary-grid td {
            vertical-align: top;
            padding: 0;
        }
        .terms-heading {
            font-size: 9.2px;
            font-weight: bold;
            color: #0b7a67;
            margin: 0 0 3px;
        }
        .terms-body {
            font-size: 8.5px;
            color: #475569;
            margin: 0;
            white-space: pre-line;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 4px 0;
            font-size: 9px;
            color: #475569;
        }
        .totals-table tr.total-row td {
            border-top: 1px solid #cbd5e1;
            padding-top: 7px;
            padding-bottom: 2px;
        }
        .totals-table tr.invoice-total-highlight td {
            background-color: #e6f4f1;
            border-top: 2px solid #0b7a67;
            border-bottom: 1px solid #b5dfd6;
            padding: 7px 9px;
        }
        .total-label {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }
        .total-value {
            font-size: 13px;
            font-weight: bold;
            color: #0b7a67;
        }
        .history-section {
            margin-top: 8px;
        }
        .recent-payment {
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-left: 4px solid #0b7a67;
            padding: 8px 12px;
            margin: 10px 0 11px;
            page-break-inside: avoid;
        }
        .recent-payment-table {
            width: 100%;
            border-collapse: collapse;
        }
        .recent-payment-table td {
            padding: 0;
            vertical-align: middle;
        }
        .recent-payment-label {
            font-size: 9.5px;
            font-weight: bold;
            color: #065f46;
        }
        .recent-payment-meta {
            font-size: 8.4px;
            color: #047857;
            margin-top: 2px;
        }
        .recent-payment-meta .sep {
            color: #6ee7b7;
            margin: 0 3px;
        }
        .recent-payment-amount {
            font-size: 12px;
            font-weight: bold;
            color: #0b7a67;
            text-align: right;
            white-space: nowrap;
        }
        .due-banner {
            background-color: #0b7a67;
            color: #ffffff;
            padding: 13px 16px;
            page-break-inside: avoid;
        }
        .due-banner-table {
            width: 100%;
            border-collapse: collapse;
        }
        .due-banner-table td {
            padding: 0;
        }
        .due-label {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 0.6px;
            color: #ccfbe8;
            text-transform: uppercase;
            margin-bottom: 3px;
        }
        .due-val {
            font-size: 14.5px;
            font-weight: bold;
            color: #ffffff;
        }
        .due-val-lg {
            font-size: 17.5px;
            font-weight: bold;
            color: #ffffff;
        }
        .bank-details-box {
            margin-top: 12px;
            padding: 9px 12px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #0b7a67;
            page-break-inside: avoid;
        }
        .bank-details-eyebrow {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #0b7a67;
            margin: 0 0 5px;
        }
        .bank-details-table {
            width: 100%;
            border-collapse: collapse;
        }
        .bank-details-table td {
            padding: 0;
            vertical-align: top;
        }
        .bank-details-line {
            font-size: 8.6px;
            color: #1e293b;
            margin: 1.5px 0;
        }
        .bank-details-label {
            color: #475569;
        }
        .bank-details-ref {
            font-size: 8px;
            color: #475569;
            margin: 4px 0 0;
        }
        .warranty-box {
            margin-top: 13px;
            page-break-inside: avoid;
        }
        .warranty-title {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px;
        }
        .warranty-subtitle {
            font-size: 8.8px;
            font-weight: bold;
            color: #1e293b;
            margin: 2px 0 3px;
        }
        .warranty-list {
            margin: 2px 0 6px 14px;
            padding: 0;
            font-size: 8.2px;
            color: #475569;
            line-height: 1.38;
        }
        .warranty-list li {
            margin-bottom: 1.5px;
        }
        .warranty-ack {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }
        .warranty-statement {
            font-size: 8.2px;
            color: #334155;
            margin: 0;
            line-height: 1.4;
        }
        .sig-line {
            border-bottom: 1px solid #94a3b8;
            height: 18px;
            margin-bottom: 2px;
        }
        .sig-label {
            font-size: 7.5px;
            color: #64748b;
            text-align: center;
        }
        .footer {
            margin-top: 14px;
            border-top: 1px solid #e2e8f0;
            padding-top: 9px;
            text-align: left;
            page-break-inside: avoid;
        }
        .footer-thanks {
            font-size: 9.5px;
            font-weight: bold;
            color: #0b7a67;
            margin: 0 0 2px;
        }
        .footer-note {
            font-size: 8px;
            color: #64748b;
            margin: 0;
        }
    </style>
</head>
<body>
    @php
        $companyAddress = $company->formattedAddress();
        $contactParts = array_filter([
            $company->phone ? trim((string) $company->phone) : '',
            $company->email ? trim((string) $company->email) : '',
            $company->website ? trim((string) $company->website) : '',
        ], fn (string $v): bool => $v !== '');
        $companyContacts = implode(' | ', $contactParts);
        $issuedAt = ($issuedAt ?? $report->billing_document_generated_at ?? $report->submitted_at ?? now($tz))->timezone($tz);

        $termsRaw = trim((string) ($terms ?? ''));
        $termsLines = $termsRaw !== '' ? preg_split('/\r\n|\r|\n/', $termsRaw) : [];
        $termsHeading = '';
        $termsBody = '';
        if (! empty($termsLines)) {
            $termsHeading = trim((string) array_shift($termsLines));
            $termsBody = trim(implode("\n", $termsLines));
        } elseif ($documentType === 'invoice') {
            $termsHeading = 'Payment due within 7 days';
            $termsBody = "Use {$documentNumber} as the reference on all bank transfers and receipts.";
        }
        $needsReferenceNote = $documentType === 'invoice'
            && $termsRaw !== ''
            && ! str_contains($termsRaw, (string) $documentNumber);

        $rowIndex = 0;
        $hasItems = $report->materials->isNotEmpty() || $report->expenses->isNotEmpty();

        $worksiteParts = array_filter([
            $worksite?->site_name,
            $worksite?->site_code,
            $worksite?->contact_number,
        ]);
        $locationParts = array_filter([
            $worksite?->address_line_1,
            $worksite?->town?->name,
            $worksite?->district?->name ? $worksite->district->name.' District' : null,
        ]);
    @endphp

    {{-- Minimalist Header --}}
    <div class="header">
        <table class="header-table">
            <tr>
                @if (! empty($companyLogoDataUri))
                    <td style="width: 68px; padding-right: 10px; vertical-align: middle;">
                        <img src="{{ $companyLogoDataUri }}" alt="{{ $company->company_name }}" class="company-logo">
                    </td>
                @endif
                <td style="padding-right: 12px;">
                    <p class="company-name">{{ $company->company_name }}</p>
                    @if ($company->tagline)
                        <p class="company-tagline">{{ $company->tagline }}</p>
                    @endif
                    @if ($companyAddress !== '')
                        <p class="company-meta">{{ $companyAddress }}</p>
                    @endif
                    @if ($companyContacts !== '')
                        <p class="company-meta">{{ $companyContacts }}</p>
                    @endif
                </td>
                <td class="doc-box" style="width: 185px;">
                    <p class="doc-type">{{ $documentLabel }}</p>
                    <p class="doc-number">{{ $documentNumber }}</p>
                    <p class="doc-meta-strong">Issued {{ $issuedAt->format('d M Y, h:i A') }}</p>
                    @if ($company->registration_number)
                        <p class="doc-meta">Business Reg. No. {{ $company->registration_number }}</p>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    {{-- Borderless 2-Column Metadata --}}
    <table class="meta-grid">
        <tr>
            <td style="width: 52%; padding-right: 16px;">
                <p class="eyebrow">Bill To</p>
                <p class="meta-title">
                    {{ $customer?->user?->name ?? 'N/A' }}@if ($customer?->customer_code)<span class="sep">/</span>{{ $customer->customer_code }}@endif
                </p>
                @if ($customer?->user?->phone || $customer?->user?->email)
                    <p class="meta-line">
                        @if ($customer?->user?->phone){{ $customer->user->phone }}@endif
                        @if ($customer?->user?->phone && $customer?->user?->email)<span class="sep">/</span>@endif
                        @if ($customer?->user?->email){{ $customer->user->email }}@endif
                    </p>
                @endif
                @if (! empty($worksiteParts))
                    <p class="meta-line">{{ implode(' / ', $worksiteParts) }}</p>
                @endif
                @if (! empty($locationParts))
                    <p class="meta-line">{{ implode(', ', $locationParts) }}</p>
                @endif
            </td>
            <td style="width: 48%;">
                <p class="eyebrow">
                    Service Visit
                    @if ($visit?->visit_number)<span class="sep">/</span>{{ $visit->visit_number }}@endif
                </p>
                <p class="meta-title">
                    {{ $report->technician_name_snapshot }}@if ($technician?->employee_code)<span class="sep">/</span>{{ $technician->employee_code }}@endif
                </p>
                <p class="meta-line">
                    Visit date <strong>{{ $visit?->scheduled_start_at?->timezone($tz)->format('d M Y') ?? $issuedAt->format('d M Y') }}</strong>
                </p>
                <p class="meta-line">
                    Arrived <strong>{{ $visit?->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                    <span class="sep">/</span>
                    Started <strong>{{ $visit?->started_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                </p>
                <p class="meta-line">
                    Completed <strong>{{ $visit?->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                </p>
                <p class="meta-line">Report <strong>{{ $report->report_number }}</strong></p>
                @if ($complaint)
                    <p class="meta-line">Complaint <strong>{{ $complaint->complaint_number }}</strong></p>
                @endif
            </td>
        </tr>
    </table>

    {{-- Combined Materials & Services Table --}}
    <table class="section-bar">
        <tr>
            <td><div class="section-heading">Materials &amp; services</div></td>
            <td class="currency-note">Amounts in {{ $currency }}</td>
        </tr>
    </table>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 39%;">Description</th>
                <th style="width: 18%;">Part code</th>
                <th style="width: 15%;" class="text-right">Quantity</th>
                <th style="width: 13%;" class="text-right">Unit price</th>
                <th style="width: 15%;" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @if ($hasItems)
                @foreach ($report->materials as $material)
                    @php
                        $unitCost = (float) ($material->unit_cost ?? 0);
                        $lineTotal = round((float) $material->quantity * $unitCost, 2);
                    @endphp
                    <tr class="{{ $rowIndex % 2 === 1 ? 'row-alt' : '' }}">
                        <td>
                            <strong>{{ $material->material_name }}</strong>
                            @if ($material->notes)
                                <span class="item-note">{{ $material->notes }}</span>
                            @endif
                        </td>
                        <td class="muted">{{ $material->part_code ?: '-' }}</td>
                        <td class="text-right muted">{{ number_format((float) $material->quantity, 2) }} {{ $material->unit }}</td>
                        <td class="text-right muted">{{ number_format($unitCost, 2) }}</td>
                        <td class="text-right"><strong>{{ number_format($lineTotal, 2) }}</strong></td>
                    </tr>
                    @php $rowIndex++; @endphp
                @endforeach

                @foreach ($report->expenses as $expense)
                    <tr class="{{ $rowIndex % 2 === 1 ? 'row-alt' : '' }}">
                        <td>
                            <strong>{{ $expense->expense_name }}</strong>
                            @if ($expense->notes)
                                <span class="item-note">{{ $expense->notes }}</span>
                            @endif
                        </td>
                        <td class="muted">-</td>
                        <td class="text-right muted">-</td>
                        <td class="text-right muted">-</td>
                        <td class="text-right"><strong>{{ number_format((float) $expense->price, 2) }}</strong></td>
                    </tr>
                    @php $rowIndex++; @endphp
                @endforeach
            @else
                <tr>
                    <td colspan="5" class="muted text-center" style="padding: 12px 8px;">No materials or service charges recorded for this job.</td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- Terms & Totals Block --}}
    <table class="summary-grid">
        <tr>
            <td style="width: 52%; padding-right: 18px;">
                @if ($termsHeading !== '')
                    <p class="terms-heading">{{ $termsHeading }}</p>
                @endif
                @if ($termsBody !== '')
                    <p class="terms-body">{{ $termsBody }}</p>
                @endif
                @if ($needsReferenceNote)
                    <p class="terms-body" style="margin-top: 3px;">Use {{ $documentNumber }} as the reference on all bank transfers and receipts.</p>
                @endif
            </td>
            <td style="width: 48%;">
                <table class="totals-table">
                    <tr>
                        <td>Materials subtotal</td>
                        <td class="text-right"><strong>{{ number_format($materialsTotal, 2) }}</strong></td>
                    </tr>
                    <tr>
                        <td>Service subtotal</td>
                        <td class="text-right"><strong>{{ number_format($expensesTotal, 2) }}</strong></td>
                    </tr>
                    <tr class="total-row {{ $documentType === 'invoice' ? 'invoice-total-highlight' : '' }}">
                        <td class="total-label">{{ $documentType === 'invoice' ? 'INVOICE TOTAL' : 'GRAND TOTAL' }}</td>
                        <td class="text-right total-value">{{ $currency }} {{ number_format($grandTotal, 2) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Invoice Payment History & Total Due Banner --}}
    @if ($documentType === 'invoice' && ! empty($paymentHistory))
        @include('reports.partials.invoice-payment-history-pdf')
    @endif

    {{-- Default Company Bank Details (Invoices Only) --}}
    @if ($documentType === 'invoice')
        @include('reports.partials.invoice-bank-details-pdf')
    @endif

    {{-- Invoice Warranty & Responsibility Statement --}}
    @if ($documentType === 'invoice')
        @include('reports.partials.invoice-warranty-pdf')
    @endif

    {{-- Minimalist Footer --}}
    <div class="footer">
        <p class="footer-thanks">Thank you for choosing {{ $company->company_name }}.</p>
        <p class="footer-note">
            @if ($documentType === 'quotation')
                This is a system-generated quotation and not a tax invoice. All times are in {{ $tz }}.
            @else
                System-generated invoice for completed field maintenance services. All times are in {{ $tz }}.
            @endif
        </p>
    </div>
</body>
</html>
