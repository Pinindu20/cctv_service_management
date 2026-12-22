<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $documentNumber }} — {{ $documentLabel }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #1e293b;
            line-height: 1.45;
            margin: 0;
            padding: 20px 24px;
        }
        .header {
            background-color: #0f172a;
            color: #ffffff;
            padding: 18px 20px;
            border-radius: 6px;
            margin-bottom: 16px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            vertical-align: top;
        }
        .company-logo {
            max-height: 52px;
            max-width: 120px;
            margin-right: 12px;
            border-radius: 4px;
            background-color: #ffffff;
            padding: 3px;
        }
        .company-name {
            font-size: 17px;
            font-weight: bold;
            margin: 0;
            color: #ffffff;
        }
        .company-tagline {
            font-size: 10px;
            color: #93c5fd;
            margin: 2px 0 4px;
        }
        .company-meta {
            font-size: 9px;
            color: #cbd5e1;
            margin: 1px 0;
        }
        .doc-box {
            text-align: right;
            white-space: nowrap;
        }
        .doc-type {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: 1.5px;
            color: {{ $documentType === 'invoice' ? '#4ade80' : '#60a5fa' }};
            margin: 0;
        }
        .doc-number {
            font-size: 12px;
            font-weight: bold;
            color: #ffffff;
            margin: 3px 0;
        }
        .doc-meta {
            font-size: 9px;
            color: #cbd5e1;
            margin: 1px 0;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-grid td {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            vertical-align: top;
            width: 50%;
        }
        .label {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            display: block;
            margin-bottom: 2px;
        }
        .value {
            font-size: 11px;
            color: #0f172a;
            font-weight: bold;
        }
        .subvalue {
            font-size: 10px;
            color: #475569;
        }
        .section {
            margin-bottom: 14px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            overflow: hidden;
        }
        .section-title {
            background-color: #eff6ff;
            color: #1e3a8a;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 6px 10px;
            border-bottom: 1px solid #cbd5e1;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
        }
        .items-table th, .items-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            font-size: 10px;
            text-align: left;
        }
        .items-table th {
            background-color: #f8fafc;
            color: #334155;
            font-weight: bold;
        }
        .subtotal-row td {
            background-color: #f8fafc;
            font-weight: bold;
            color: #0f172a;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .totals-wrapper {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            margin-bottom: 14px;
        }
        .totals-wrapper td.spacer {
            width: 55%;
            vertical-align: top;
            padding-right: 14px;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
            font-size: 10.5px;
        }
        .grand-total td {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 12.5px;
            font-weight: bold;
        }
        .terms-box {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 8px 10px;
            background-color: #f8fafc;
            font-size: 9.5px;
            color: #334155;
            white-space: pre-line;
        }
        .footer {
            margin-top: 16px;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 9px;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    @php
        $companyAddress = $company->formattedAddress();
        $companyContacts = $company->contactSummary();
        $issuedAt = ($issuedAt ?? $report->billing_document_generated_at ?? $report->submitted_at ?? now($tz))->timezone($tz);
    @endphp

    {{-- Header with Company Details + Document Metadata --}}
    <div class="header">
        <table class="header-table">
            <tr>
                @if (! empty($companyLogoDataUri))
                    <td style="width: 128px;">
                        <img src="{{ $companyLogoDataUri }}" alt="{{ $company->company_name }}" class="company-logo">
                    </td>
                @endif
                <td>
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
                    @if ($company->registration_number)
                        <p class="company-meta">Business Reg. No: {{ $company->registration_number }}</p>
                    @endif
                </td>
                <td class="doc-box" style="width: 210px;">
                    <p class="doc-type">{{ $documentLabel }}</p>
                    <p class="doc-number">{{ $documentNumber }}</p>
                    <p class="doc-meta">Issued: {{ $issuedAt->format('d M Y, h:i A') }} ({{ $tz }})</p>
                    <p class="doc-meta">Report Ref: {{ $report->report_number }}</p>
                    @if ($complaint)
                        <p class="doc-meta">Complaint Ref: {{ $complaint->complaint_number }}</p>
                    @endif
                    @if ($visit)
                        <p class="doc-meta">Visit Ref: {{ $visit->visit_number }}</p>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    {{-- Customer, Worksite & Date/Time Header Grid --}}
    <table class="meta-grid">
        <tr>
            <td>
                <span class="label">Bill To — Customer &amp; Worksite</span>
                <span class="value">{{ $customer?->user?->name ?? 'N/A' }}@if ($customer?->customer_code) ({{ $customer->customer_code }})@endif</span><br>
                @if ($customer?->user?->phone || $customer?->user?->email)
                    <span class="subvalue">
                        @if ($customer?->user?->phone)Tel: {{ $customer->user->phone }}@endif
                        @if ($customer?->user?->phone && $customer?->user?->email) &middot; @endif
                        @if ($customer?->user?->email){{ $customer->user->email }}@endif
                    </span><br>
                @endif
                <span class="subvalue"><strong>Worksite:</strong> {{ $worksite?->site_name ?? '—' }}@if ($worksite?->site_code) ({{ $worksite->site_code }})@endif</span><br>
                <span class="subvalue">
                    {{ $worksite?->address_line_1 ?? '' }}@if ($worksite?->district?->name || $worksite?->town?->name), {{ trim(($worksite?->town?->name ?? '').' '.($worksite?->district?->name ?? '')) }}@endif
                </span><br>
                @if ($worksite?->contact_number)
                    <span class="subvalue">Site Contact: {{ $worksite->contact_number }}</span>
                @endif
            </td>
            <td>
                <span class="label">Job &amp; Date / Time Details</span>
                <span class="value">{{ $complaint?->title ?? 'Field Maintenance Service' }}</span><br>
                <span class="subvalue"><strong>Technician:</strong> {{ $report->technician_name_snapshot }}@if ($technician?->employee_code) ({{ $technician->employee_code }})@endif</span><br>
                <span class="subvalue"><strong>Visit Date:</strong> {{ $visit?->scheduled_start_at?->timezone($tz)->format('d M Y') ?? $issuedAt->format('d M Y') }}</span><br>
                <span class="subvalue">
                    <strong>Arrived:</strong> {{ $visit?->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }} &middot;
                    <strong>Started:</strong> {{ $visit?->started_at?->timezone($tz)->format('h:i A') ?? '—' }} &middot;
                    <strong>Completed:</strong> {{ $visit?->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}
                </span><br>
                <span class="subvalue"><strong>Document Date:</strong> {{ $issuedAt->format('d M Y, h:i A') }} ({{ $tz }})</span>
            </td>
        </tr>
    </table>

    {{-- Used Materials Table --}}
    <div class="section">
        <div class="section-title">Used Materials ({{ $report->materials->count() }})</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 30px;" class="text-center">#</th>
                    <th>Material / Component</th>
                    <th style="width: 85px;">Part Code</th>
                    <th style="width: 80px;" class="text-center">Qty &amp; Unit</th>
                    <th style="width: 95px;" class="text-right">Unit Price ({{ $currency }})</th>
                    <th style="width: 100px;" class="text-right">Total ({{ $currency }})</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report->materials as $index => $material)
                    @php
                        $unitCost = (float) ($material->unit_cost ?? 0);
                        $lineTotal = round((float) $material->quantity * $unitCost, 2);
                    @endphp
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td>
                            <strong>{{ $material->material_name }}</strong>
                            @if ($material->notes)
                                <br><span style="color: #64748b; font-size: 9px;">{{ $material->notes }}</span>
                            @endif
                        </td>
                        <td>{{ $material->part_code ?: '—' }}</td>
                        <td class="text-center">{{ number_format((float) $material->quantity, 2) }} {{ $material->unit }}</td>
                        <td class="text-right">{{ number_format($unitCost, 2) }}</td>
                        <td class="text-right">{{ number_format($lineTotal, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center" style="color: #64748b; padding: 10px;">No materials recorded for this job.</td>
                    </tr>
                @endforelse
                <tr class="subtotal-row">
                    <td colspan="5" class="text-right">Materials Subtotal ({{ $currency }})</td>
                    <td class="text-right">{{ number_format($materialsTotal, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- Other Expenses Table --}}
    <div class="section">
        <div class="section-title">Other Expenses &amp; Service Charges ({{ $report->expenses->count() }})</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 30px;" class="text-center">#</th>
                    <th>Expense Name</th>
                    <th>Notes / Remarks</th>
                    <th style="width: 110px;" class="text-right">Price ({{ $currency }})</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($report->expenses as $index => $expense)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td><strong>{{ $expense->expense_name }}</strong></td>
                        <td>{{ $expense->notes ?: '—' }}</td>
                        <td class="text-right">{{ number_format((float) $expense->price, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="text-center" style="color: #64748b; padding: 10px;">No additional expenses recorded for this job.</td>
                    </tr>
                @endforelse
                <tr class="subtotal-row">
                    <td colspan="3" class="text-right">Other Expenses Subtotal ({{ $currency }})</td>
                    <td class="text-right">{{ number_format($expensesTotal, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- Grand Total & Terms --}}
    <table class="totals-wrapper">
        <tr>
            <td class="spacer">
                @if ($terms)
                    <div class="terms-box"><strong>{{ $documentLabel }} Terms &amp; Notes:</strong>
{{ $terms }}</div>
                @endif
            </td>
            <td style="vertical-align: top;">
                <table class="totals-table">
                    <tr>
                        <td>Materials Subtotal</td>
                        <td class="text-right">{{ $currency }} {{ number_format($materialsTotal, 2) }}</td>
                    </tr>
                    <tr>
                        <td>Other Expenses Subtotal</td>
                        <td class="text-right">{{ $currency }} {{ number_format($expensesTotal, 2) }}</td>
                    </tr>
                    <tr class="grand-total">
                        <td>GRAND TOTAL</td>
                        <td class="text-right">{{ $currency }} {{ number_format($grandTotal, 2) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="footer">
        Thank you for choosing {{ $company->company_name }}. Generated on {{ now($tz)->format('d M Y, h:i A') }} ({{ $tz }}).
        @if ($documentType === 'quotation')
            This is a system-generated quotation and not a tax invoice.
        @else
            This is a system-generated invoice issued for completed field maintenance services.
        @endif
    </div>
</body>
</html>
