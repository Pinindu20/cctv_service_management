<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->report_number }} — Service Report</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #1e293b;
            line-height: 1.45;
            margin: 0;
            padding: 18px 22px;
        }
        .header {
            background-color: #0f172a;
            color: #ffffff;
            padding: 16px 20px;
            border-radius: 6px;
            margin-bottom: 16px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .brand-title {
            font-size: 16px;
            font-weight: bold;
            margin: 0;
            color: #ffffff;
        }
        .brand-sub {
            font-size: 10px;
            color: #93c5fd;
            margin: 2px 0 0;
        }
        .report-badge {
            text-align: right;
            font-size: 12px;
            font-weight: bold;
            color: #ffffff;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-grid td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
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
            margin-bottom: 12px;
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
        .section-body {
            padding: 8px 10px;
            white-space: pre-line;
        }
        .materials-table {
            width: 100%;
            border-collapse: collapse;
        }
        .materials-table th, .materials-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
            font-size: 10px;
        }
        .materials-table th {
            background-color: #f8fafc;
            color: #334155;
            font-weight: bold;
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
            max-height: 170px;
            border-radius: 4px;
        }
        .footer-sign {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
        }
        .footer-sign td {
            width: 50%;
            border: 1px solid #cbd5e1;
            padding: 10px;
            vertical-align: top;
        }
        .sign-img {
            max-height: 70px;
            margin-top: 6px;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <p class="brand-title">{{ $companyName }}</p>
                    <p class="brand-sub">Official CCTV &amp; Network Field Service Report</p>
                </td>
                <td class="report-badge">
                    <div>{{ $report->report_number }}</div>
                    <div style="font-size: 9px; font-weight: normal; color: #cbd5e1;">
                        Submitted: {{ $report->submitted_at?->timezone($tz)->format('d M Y, h:i A') }} ({{ $tz }})
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-grid">
        <tr>
            <td>
                <span class="label">Complaint &amp; Ticket Info</span>
                <span class="value">{{ $complaint?->complaint_number ?? 'N/A' }} — {{ $complaint?->title }}</span><br>
                <span class="subvalue">Category: {{ $complaint?->category?->name }} / {{ $complaint?->serviceType?->name }}</span><br>
                <span class="subvalue">Priority: {{ $complaint?->priority?->name }} &middot; Outcome: {{ ucwords(str_replace('_', ' ', $report->resolution_outcome)) }}</span>
            </td>
            <td>
                <span class="label">Customer &amp; Worksite</span>
                <span class="value">{{ $customer?->user?->name }} ({{ $customer?->customer_code }})</span><br>
                <span class="subvalue">{{ $worksite?->site_name }} — {{ $worksite?->address_line_1 }}</span><br>
                <span class="subvalue">{{ $worksite?->district?->name }} / {{ $worksite?->town?->name }} &middot; Tel: {{ $worksite?->contact_number ?: $customer?->user?->phone }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="label">Assigned Field Technician</span>
                <span class="value">{{ $report->technician_name_snapshot }}</span><br>
                <span class="subvalue">{{ $technician?->employee_code }} &middot; {{ $technician?->position?->name ?? 'Field Technician' }}</span><br>
                <span class="subvalue">Phone: {{ $technician?->user?->phone ?? '—' }}</span>
            </td>
            <td>
                <span class="label">Visit Timeline ({{ $visit?->visit_number }})</span>
                <span class="value">Visit Date: {{ $visit?->scheduled_start_at?->timezone($tz)->format('d M Y') ?? '—' }}</span><br>
                <span class="subvalue">Arrival Time: {{ $visit?->arrived_at?->timezone($tz)->format('h:i A') ?? '—' }} &middot; Start Time: {{ $visit?->started_at?->timezone($tz)->format('h:i A') ?? '—' }}</span><br>
                <span class="subvalue">Completion Time: {{ $visit?->completed_at?->timezone($tz)->format('h:i A') ?? '—' }}</span>
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Problem Description &amp; Findings</div>
        <div class="section-body"><strong>Problem Description:</strong>
{{ $report->problem_description ?: ($complaint?->description ?? 'N/A') }}

@if ($report->problems_identified)
<strong>Problems Identified:</strong>
{{ $report->problems_identified }}
@endif
@if ($report->diagnosis)
<strong>Technical Diagnosis:</strong>
{{ $report->diagnosis }}
@endif</div>
    </div>

    <div class="section">
        <div class="section-title">Work Performed &amp; Replaced Equipment</div>
        <div class="section-body"><strong>Work Performed:</strong>
{{ $report->work_performed }}

@if ($report->replaced_equipment)
<strong>Replaced Equipment:</strong>
{{ $report->replaced_equipment }}
@endif
@if ($report->recommendations)
<strong>Recommendations:</strong>
{{ $report->recommendations }}
@endif
@if ($report->additional_notes)
<strong>Additional Notes:</strong>
{{ $report->additional_notes }}
@endif</div>
    </div>

    @if ($report->materials->isNotEmpty())
        <div class="section">
            <div class="section-title">Used Materials ({{ $report->materials->count() }})</div>
            <table class="materials-table">
                <thead>
                    <tr>
                        <th>Material / Component</th>
                        <th>Part Code</th>
                        <th>Quantity</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report->materials as $material)
                        <tr>
                            <td>{{ $material->material_name }}</td>
                            <td>{{ $material->part_code ?: '—' }}</td>
                            <td>{{ number_format((float) $material->quantity, 2) }} {{ $material->unit }}</td>
                            <td>{{ $material->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($beforeImages !== [])
        <div class="section">
            <div class="section-title">Before Service Photographs</div>
            <table class="photo-grid">
                @foreach (array_chunk($beforeImages, 2) as $row)
                    <tr>
                        @foreach ($row as $img)
                            <td>
                                <img src="{{ $img['data_uri'] }}" alt="Before Photo">
                                <div class="subvalue">{{ $img['caption'] ?: $img['original_name'] }}</div>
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

    @if ($afterImages !== [])
        <div class="section">
            <div class="section-title">After Service Photographs</div>
            <table class="photo-grid">
                @foreach (array_chunk($afterImages, 2) as $row)
                    <tr>
                        @foreach ($row as $img)
                            <td>
                                <img src="{{ $img['data_uri'] }}" alt="After Photo">
                                <div class="subvalue">{{ $img['caption'] ?: $img['original_name'] }}</div>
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

    <table class="footer-sign">
        <tr>
            <td>
                <span class="label">Customer Representative</span>
                <span class="value">{{ $report->customer_representative_name ?: $customer?->user?->name }}</span><br>
                <span class="subvalue">Contact: {{ $report->customer_representative_phone ?: $customer?->user?->phone }}</span><br>
                @if ($signatureDataUri)
                    <img src="{{ $signatureDataUri }}" alt="Customer Signature" class="sign-img"><br>
                    <span class="subvalue">Signed: {{ $report->signed_at?->timezone($tz)->format('d M Y, h:i A') }}</span>
                @else
                    <span class="subvalue">Digital verification via customer portal confirmation.</span>
                @endif
            </td>
            <td>
                <span class="label">Technician Sign-off</span>
                <span class="value">{{ $report->technician_name_snapshot }}</span><br>
                <span class="subvalue">Follow-up Required: {{ $report->requires_follow_up ? 'Yes' : 'No' }}</span><br>
                <span class="subvalue">Generated by {{ $companyName }} &middot; {{ now($tz)->format('d M Y, h:i A') }}</span>
            </td>
        </tr>
    </table>
</body>
</html>
