<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Analytics Report</title>
    <style>
        @page { margin: 18px 22px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0f172a; line-height: 1.4; }
        h1 { font-size: 17px; margin: 0 0 2px; color: #0f1e3a; }
        h2 { font-size: 12px; margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; color: #0f1e3a; }
        .meta { font-size: 9px; color: #475569; margin-bottom: 12px; }
        .kpi-grid { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 10px; }
        .kpi-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 9px; border-radius: 4px; vertical-align: top; }
        .kpi-label { font-size: 8px; text-transform: uppercase; color: #64748b; }
        .kpi-value { font-size: 14px; font-weight: bold; color: #0f172a; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data th { background: #0f1e3a; color: #ffffff; text-align: left; padding: 5px 6px; font-size: 9px; font-weight: bold; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 4px 6px; font-size: 9px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        .num { text-align: right; }
        .two-col { width: 100%; border-collapse: collapse; }
        .two-col td.col { width: 50%; vertical-align: top; padding-right: 10px; }
        .two-col td.col:last-child { padding-right: 0; padding-left: 10px; }
        .badge { display: inline-block; padding: 1px 5px; border-radius: 3px; font-size: 8px; background: #e2e8f0; color: #1e293b; }
    </style>
</head>
<body>
    <h1>{{ $companyName }} — Analytics &amp; Operations Report</h1>
    <div class="meta">
        Generated: {{ $generatedAt }} ({{ $tz }})
        @if (!empty($filters))
            &nbsp;|&nbsp; Active Filters:
            @foreach ($filters as $key => $val)
                <span class="badge">{{ str_replace('_', ' ', $key) }}: {{ $val }}</span>
            @endforeach
        @else
            &nbsp;|&nbsp; Scope: All Records
        @endif
    </div>

    <h2>Business Performance &amp; SLA Summary</h2>
    <table class="kpi-grid">
        <tr>
            <td class="kpi-box"><div class="kpi-label">Total Complaints</div><div class="kpi-value">{{ $summary['total_complaints'] }}</div></td>
            <td class="kpi-box"><div class="kpi-label">Completed</div><div class="kpi-value">{{ $summary['completed_complaints'] }}</div></td>
            <td class="kpi-box"><div class="kpi-label">Pending</div><div class="kpi-value">{{ $summary['pending_complaints'] }}</div></td>
            <td class="kpi-box"><div class="kpi-label">Repeated</div><div class="kpi-value">{{ $summary['repeated_complaints'] }}</div></td>
            <td class="kpi-box"><div class="kpi-label">SLA Breaches</div><div class="kpi-value">{{ $summary['sla_breaches'] }}</div></td>
            <td class="kpi-box"><div class="kpi-label">Avg Resolution (Hrs)</div><div class="kpi-value">{{ $summary['avg_resolution_hours'] }}h</div></td>
            <td class="kpi-box"><div class="kpi-label">PM Completion Rate</div><div class="kpi-value">{{ $summary['preventive_maintenance']['completion_rate'] }}% ({{ $summary['preventive_maintenance']['completed'] }}/{{ $summary['preventive_maintenance']['total'] }})</div></td>
        </tr>
    </table>

    <table class="two-col">
        <tr>
            <td class="col">
                <h2>Category-wise Complaints</h2>
                <table class="data">
                    <thead><tr><th>Category</th><th class="num">Complaints</th></tr></thead>
                    <tbody>
                        @forelse ($charts['by_category']['labels'] as $idx => $label)
                            <tr><td>{{ $label }}</td><td class="num">{{ $charts['by_category']['values'][$idx] ?? 0 }}</td></tr>
                        @empty
                            <tr><td colspan="2">No matching records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="col">
                <h2>District &amp; Priority Breakdown</h2>
                <table class="data">
                    <thead><tr><th>District</th><th class="num">Complaints</th></tr></thead>
                    <tbody>
                        @forelse ($charts['by_district']['labels'] as $idx => $label)
                            <tr><td>{{ $label }}</td><td class="num">{{ $charts['by_district']['values'][$idx] ?? 0 }}</td></tr>
                        @empty
                            <tr><td colspan="2">No matching district records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <table class="data">
                    <thead><tr><th>Priority</th><th class="num">Complaints</th></tr></thead>
                    <tbody>
                        @forelse ($charts['by_priority']['labels'] as $idx => $label)
                            <tr><td>{{ $label }}</td><td class="num">{{ $charts['by_priority']['values'][$idx] ?? 0 }}</td></tr>
                        @empty
                            <tr><td colspan="2">No matching priority records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <h2>Customer Analytics (Top 25)</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Code</th>
                <th>Customer Name</th>
                <th>Email</th>
                <th class="num">Total</th>
                <th class="num">Completed</th>
                <th class="num">Pending</th>
                <th class="num">Repeated</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($customers as $cust)
                <tr>
                    <td>{{ $cust->customer_code }}</td>
                    <td>{{ $cust->customer_name }}</td>
                    <td>{{ $cust->customer_email }}</td>
                    <td class="num">{{ (int) $cust->total_complaints }}</td>
                    <td class="num">{{ (int) $cust->completed_complaints }}</td>
                    <td class="num">{{ (int) $cust->pending_complaints }}</td>
                    <td class="num">{{ (int) $cust->repeated_complaints }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No customer records found.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Technician Performance &amp; Workload (Top 25)</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Code</th>
                <th>Name</th>
                <th>Position</th>
                <th class="num">Assigned</th>
                <th class="num">Completed</th>
                <th class="num">Pending</th>
                <th class="num">Active Workload</th>
                <th class="num">Avg Res (Hrs)</th>
                <th class="num">Accept %</th>
                <th class="num">Reject %</th>
                <th class="num">Rating</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($technicians as $tech)
                <tr>
                    <td>{{ $tech['employee_code'] }}</td>
                    <td>{{ $tech['name'] }}</td>
                    <td>{{ $tech['position'] }}</td>
                    <td class="num">{{ $tech['total_assigned_jobs'] }}</td>
                    <td class="num">{{ $tech['completed_jobs'] }}</td>
                    <td class="num">{{ $tech['pending_jobs'] }}</td>
                    <td class="num">{{ $tech['active_workload_visits'] }}</td>
                    <td class="num">{{ $tech['avg_resolution_hours'] }}h</td>
                    <td class="num">{{ $tech['acceptance_rate'] }}%</td>
                    <td class="num">{{ $tech['rejection_rate'] }}%</td>
                    <td class="num">{{ $tech['avg_rating'] !== null ? number_format($tech['avg_rating'], 2).'/5' : 'N/A' }}</td>
                </tr>
            @empty
                <tr><td colspan="11">No approved technician records found.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="two-col">
        <tr>
            <td class="col">
                <h2>Worksite Complaint History (Top 20)</h2>
                <table class="data">
                    <thead><tr><th>Worksite</th><th>Customer</th><th>Location</th><th class="num">Total</th><th class="num">Pending</th></tr></thead>
                    <tbody>
                        @forelse ($worksites as $site)
                            <tr>
                                <td>{{ $site->site_name }} ({{ $site->site_code }})</td>
                                <td>{{ $site->customer_name }}</td>
                                <td>{{ $site->district_name }}{{ $site->town_name ? ' / '.$site->town_name : '' }}</td>
                                <td class="num">{{ (int) $site->total_complaints }}</td>
                                <td class="num">{{ (int) $site->pending_complaints }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No worksite records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="col">
                <h2>Equipment Failure History (Top 20)</h2>
                <table class="data">
                    <thead><tr><th>Asset Tag</th><th>Equipment</th><th>Worksite</th><th class="num">Failures</th></tr></thead>
                    <tbody>
                        @forelse ($equipment as $asset)
                            <tr>
                                <td>{{ $asset->asset_tag }}</td>
                                <td>{{ $asset->asset_type }} — {{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) }}</td>
                                <td>{{ $asset->worksite_name }}</td>
                                <td class="num">{{ (int) $asset->failure_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No equipment records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
