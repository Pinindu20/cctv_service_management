<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->report_number }} — Service Report</title>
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
            font-size: 18px;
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
            margin-bottom: 12px;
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
        .ticket-strip {
            background-color: #f8fafc;
            border-left: 3px solid #0b7a67;
            padding: 8px 12px;
            margin-bottom: 14px;
        }
        .ticket-title {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px;
        }
        .ticket-meta {
            font-size: 8.6px;
            color: #475569;
            margin: 0;
        }
        .report-section {
            margin-bottom: 13px;
            page-break-inside: avoid;
        }
        .section-heading {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin: 0 0 7px;
        }
        .field-block {
            margin-bottom: 6px;
        }
        .field-label {
            font-size: 8.2px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #0b7a67;
            margin: 0 0 1.5px;
        }
        .field-value {
            font-size: 9px;
            color: #1e293b;
            margin: 0;
            white-space: pre-line;
        }
        .section-bar {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 6px;
        }
        .section-bar td {
            vertical-align: bottom;
            padding: 0;
        }
        .section-bar .section-heading {
            border-bottom: none;
            padding-bottom: 0;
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
        .totals-table {
            width: 240px;
            border-collapse: collapse;
            margin-top: 8px;
            margin-left: auto;
        }
        .totals-table td {
            padding: 3.5px 0;
            font-size: 9px;
            color: #475569;
        }
        .totals-table tr.total-row td {
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
        }
        .total-label {
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
        }
        .total-value {
            font-size: 11.5px;
            font-weight: bold;
            color: #0b7a67;
        }
        .photo-grid {
            width: 100%;
            border-collapse: collapse;
        }
        .photo-grid td {
            width: 50%;
            padding: 6px;
            vertical-align: top;
            border: 1px solid #e2e8f0;
        }
        .photo-grid img {
            max-width: 100%;
            max-height: 165px;
            border-radius: 3px;
        }
        .photo-caption {
            font-size: 8px;
            color: #64748b;
            margin-top: 3px;
        }
        .sign-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            page-break-inside: avoid;
        }
        .sign-grid td {
            width: 50%;
            padding: 10px 14px 4px 0;
            vertical-align: top;
        }
        .sign-grid td.right-col {
            padding: 10px 0 4px 14px;
        }
        .sign-img {
            max-height: 62px;
            margin-top: 6px;
            margin-bottom: 2px;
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
        $currency = $company->currency_symbol ?: 'LKR';
        $companyAddress = $company->formattedAddress();
        $contactParts = array_filter([
            $company->phone ? trim((string) $company->phone) : '',
            $company->email ? trim((string) $company->email) : '',
            $company->website ? trim((string) $company->website) : '',
        ], fn (string $v): bool => $v !== '');
        $companyContacts = implode(' | ', $contactParts);

        $worksiteParts = array_filter([
            $worksite?->site_name,
            $worksite?->site_code,
            $worksite?->contact_number ?: $customer?->user?->phone,
        ]);
        $locationParts = array_filter([
            $worksite?->address_line_1,
            $worksite?->town?->name,
            $worksite?->district?->name ? $worksite->district->name.' District' : null,
        ]);

        $materialsTotal = $report->materials->sum(fn ($m) => round((float) $m->quantity * (float) ($m->unit_cost ?? 0), 2));
        $expensesTotal = $report->expenses->sum(fn ($e) => (float) $e->price);
        $combinedTotal = round($materialsTotal + $expensesTotal, 2);
        $hasItems = $report->materials->isNotEmpty() || $report->expenses->isNotEmpty();
        $rowIndex = 0;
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
                <td class="doc-box" style="width: 190px;">
                    <p class="doc-type">SERVICE REPORT</p>
                    <p class="doc-number">{{ $report->report_number }}</p>
                    <p class="doc-meta-strong">Submitted {{ $report->submitted_at?->timezone($tz)->format('d M Y, h:i A') ?? '—' }}</p>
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
                <p class="eyebrow">Customer &amp; Worksite</p>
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
                    {{ $technician?->position?->name ?? 'Field Technician' }}@if ($technician?->user?->phone)<span class="sep">/</span>{{ $technician->user->phone }}@endif
                </p>
                <p class="meta-line">
                    Visit date <strong>{{ $visit?->scheduled_start_at?->timezone($tz)->format('d M Y') ?? '—' }}</strong>
                </p>
                <p class="meta-line">
                    Arrived <strong>{{ $visit?->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                    <span class="sep">/</span>
                    Started <strong>{{ $visit?->started_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                </p>
                <p class="meta-line">
                    Completed <strong>{{ $visit?->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}</strong>
                </p>
            </td>
        </tr>
    </table>

    {{-- Complaint & Ticket Strip --}}
    <div class="ticket-strip">
        <p class="eyebrow" style="margin-bottom: 2px;">Complaint &amp; Ticket</p>
        <p class="ticket-title">{{ $complaint?->complaint_number ?? 'N/A' }}@if ($complaint?->title) — {{ $complaint->title }}@endif</p>
        <p class="ticket-meta">
            Category: <strong>{{ $complaint?->category?->name ?? '—' }} / {{ $complaint?->serviceType?->name ?? '—' }}</strong>
            &nbsp;&middot;&nbsp; Priority: <strong>{{ $complaint?->priority?->name ?? '—' }}</strong>
            &nbsp;&middot;&nbsp; Outcome: <strong>{{ ucwords(str_replace('_', ' ', $report->resolution_outcome)) }}</strong>
            &nbsp;&middot;&nbsp; Follow-up: <strong>{{ $report->requires_follow_up ? 'Yes' : 'No' }}</strong>
        </p>
    </div>

    {{-- Problem Description & Findings --}}
    <div class="report-section">
        <div class="section-heading">Problem description &amp; findings</div>
        <div class="field-block">
            <p class="field-label">Problem description</p>
            <p class="field-value">{{ $report->problem_description ?: ($complaint?->description ?? 'N/A') }}</p>
        </div>
        @if ($report->problems_identified)
            <div class="field-block">
                <p class="field-label">Problems identified</p>
                <p class="field-value">{{ $report->problems_identified }}</p>
            </div>
        @endif
        @if ($report->diagnosis)
            <div class="field-block">
                <p class="field-label">Technical diagnosis</p>
                <p class="field-value">{{ $report->diagnosis }}</p>
            </div>
        @endif
    </div>

    {{-- Work Performed & Replaced Equipment --}}
    <div class="report-section">
        <div class="section-heading">Work performed &amp; replaced equipment</div>
        <div class="field-block">
            <p class="field-label">Work performed</p>
            <p class="field-value">{{ $report->work_performed }}</p>
        </div>
        @if ($report->replaced_equipment)
            <div class="field-block">
                <p class="field-label">Replaced equipment</p>
                <p class="field-value">{{ $report->replaced_equipment }}</p>
            </div>
        @endif
        @if ($report->recommendations)
            <div class="field-block">
                <p class="field-label">Recommendations</p>
                <p class="field-value">{{ $report->recommendations }}</p>
            </div>
        @endif
        @if ($report->additional_notes)
            <div class="field-block">
                <p class="field-label">Additional notes</p>
                <p class="field-value">{{ $report->additional_notes }}</p>
            </div>
        @endif
    </div>

    {{-- Combined Materials & Services Table --}}
    @if ($hasItems)
        <div class="report-section">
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
                            <td class="text-right muted">{{ $material->unit_cost !== null ? number_format($unitCost, 2) : '-' }}</td>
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
                </tbody>
            </table>

            <table class="totals-table">
                <tr>
                    <td>Materials subtotal</td>
                    <td class="text-right"><strong>{{ number_format($materialsTotal, 2) }}</strong></td>
                </tr>
                <tr>
                    <td>Service subtotal</td>
                    <td class="text-right"><strong>{{ number_format($expensesTotal, 2) }}</strong></td>
                </tr>
                <tr class="total-row">
                    <td class="total-label">TOTAL</td>
                    <td class="text-right total-value">{{ $currency }} {{ number_format($combinedTotal, 2) }}</td>
                </tr>
            </table>
        </div>
    @endif

    {{-- Before Service Photographs --}}
    @if ($beforeImages !== [])
        <div class="report-section">
            <div class="section-heading">Before service photographs</div>
            <table class="photo-grid">
                @foreach (array_chunk($beforeImages, 2) as $row)
                    <tr>
                        @foreach ($row as $img)
                            <td>
                                <img src="{{ $img['data_uri'] }}" alt="Before Photo">
                                <div class="photo-caption">{{ $img['caption'] ?: $img['original_name'] }}</div>
                            </td>
                        @endforeach
                        @if (count($row) === 1)
                            <td></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    {{-- After Service Photographs --}}
    @if ($afterImages !== [])
        <div class="report-section">
            <div class="section-heading">After service photographs</div>
            <table class="photo-grid">
                @foreach (array_chunk($afterImages, 2) as $row)
                    <tr>
                        @foreach ($row as $img)
                            <td>
                                <img src="{{ $img['data_uri'] }}" alt="After Photo">
                                <div class="photo-caption">{{ $img['caption'] ?: $img['original_name'] }}</div>
                            </td>
                        @endforeach
                        @if (count($row) === 1)
                            <td></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    {{-- Sign-off --}}
    <table class="sign-grid">
        <tr>
            <td>
                <p class="eyebrow">Customer Representative</p>
                <p class="meta-title">{{ $report->customer_representative_name ?: $customer?->user?->name }}</p>
                <p class="meta-line">Contact: {{ $report->customer_representative_phone ?: $customer?->user?->phone }}</p>
                @if ($signatureDataUri)
                    <img src="{{ $signatureDataUri }}" alt="Customer Signature" class="sign-img">
                    <p class="meta-line">Signed {{ $report->signed_at?->timezone($tz)->format('d M Y, h:i A') }}</p>
                @else
                    <p class="meta-line muted" style="margin-top: 6px;">Digital verification via customer portal confirmation.</p>
                @endif
            </td>
            <td class="right-col">
                <p class="eyebrow">Technician Sign-off</p>
                <p class="meta-title">{{ $report->technician_name_snapshot }}</p>
                <p class="meta-line">Follow-up required: <strong>{{ $report->requires_follow_up ? 'Yes' : 'No' }}</strong></p>
                <p class="meta-line">Generated {{ now($tz)->format('d M Y, h:i A') }}</p>
            </td>
        </tr>
    </table>

    {{-- Minimalist Footer --}}
    <div class="footer">
        <p class="footer-thanks">Thank you for choosing {{ $company->company_name }}.</p>
        <p class="footer-note">System-generated field service report. All times are in {{ $tz }}.</p>
    </div>
</body>
</html>
