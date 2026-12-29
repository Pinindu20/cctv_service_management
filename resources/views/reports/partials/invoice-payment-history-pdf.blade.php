@php
    $prevInvoices = $paymentHistory['previous_outstanding_invoices'] ?? collect();
    $existingAmount = (float) ($paymentHistory['existing_outstanding_amount'] ?? 0);
    $existingPaid = (float) ($paymentHistory['existing_outstanding_paid'] ?? 0);
    $existingRemaining = (float) ($paymentHistory['existing_outstanding_remaining'] ?? 0);
    $prevTotal = (float) ($paymentHistory['previous_outstanding_total'] ?? 0);
    $currentAmount = (float) ($paymentHistory['current_invoice_amount'] ?? $grandTotal);
    $currentPaid = (float) ($paymentHistory['current_invoice_paid'] ?? 0);
    $currentRemaining = isset($paymentHistory['current_invoice_remaining'])
        ? (float) $paymentHistory['current_invoice_remaining']
        : max(0.0, $currentAmount - $currentPaid);
    $totalDue = (float) ($paymentHistory['total_amount_due'] ?? ($currentRemaining + $prevTotal));
    $lastPayment = $paymentHistory['last_payment'] ?? null;

    $appliedText = '';
    if ($lastPayment && ! empty($lastPayment['invoice_numbers'])) {
        $nums = array_values($lastPayment['invoice_numbers']);
        if (count($nums) === 1) {
            $appliedText = $nums[0];
        } elseif (count($nums) === 2) {
            $appliedText = $nums[0].' and '.$nums[1];
        } else {
            $last = array_pop($nums);
            $appliedText = implode(', ', $nums).' and '.$last;
        }
    }
@endphp

<div class="history-section">
    <div class="section-heading">Previous outstanding invoices</div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24%;">Invoice</th>
                <th style="width: 20%;">Issued</th>
                <th style="width: 19%;" class="text-right">Invoiced</th>
                <th style="width: 18%;" class="text-right">Paid</th>
                <th style="width: 19%;" class="text-right">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($prevInvoices as $index => $prevInvoice)
                <tr class="{{ $index % 2 === 1 ? 'row-alt' : '' }}">
                    <td><strong>{{ $prevInvoice->invoice_number }}</strong></td>
                    <td class="muted">{{ $prevInvoice->issued_at?->timezone($tz)->format('d M Y') ?? '—' }}</td>
                    <td class="text-right">{{ number_format((float) $prevInvoice->invoice_amount, 2) }}</td>
                    <td class="text-right">{{ number_format((float) $prevInvoice->paid_amount, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format((float) $prevInvoice->remaining_amount, 2) }}</strong></td>
                </tr>
            @endforeach
            @if ($existingRemaining > 0)
                <tr class="{{ $prevInvoices->count() % 2 === 1 ? 'row-alt' : '' }}">
                    <td><strong>Existing Outstanding</strong></td>
                    <td class="muted">Opening</td>
                    <td class="text-right">{{ number_format($existingAmount, 2) }}</td>
                    <td class="text-right">{{ number_format($existingPaid, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format($existingRemaining, 2) }}</strong></td>
                </tr>
            @endif
            @if ($prevInvoices->isEmpty() && $existingRemaining <= 0)
                <tr>
                    <td colspan="5" class="muted" style="text-align: center; padding: 10px 8px;">No previous invoices with outstanding balances.</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="recent-payment">
        <table class="recent-payment-table">
            <tr>
                <td style="padding-right: 12px;">
                    <div class="recent-payment-label">Most Recent Payment</div>
                    <div class="recent-payment-meta">
                        @if ($lastPayment)
                            @if (! empty($lastPayment['paid_at']))
                                {{ $lastPayment['paid_at']->timezone($tz)->format('d M Y, h:i A') }}
                            @endif
                            @if ($appliedText !== '')
                                @if (! empty($lastPayment['paid_at'])) <span class="sep">/</span> @endif Applied to {{ $appliedText }}
                            @endif
                        @else
                            No payments recorded yet
                        @endif
                    </div>
                </td>
                <td class="recent-payment-amount" style="width: 155px;">
                    {{ $currency }} {{ number_format($lastPayment ? (float) $lastPayment['amount'] : 0.0, 2) }}
                </td>
            </tr>
        </table>
    </div>

    <div class="due-banner">
        <table class="due-banner-table">
            <tr>
                <td style="width: 30%; vertical-align: bottom;">
                    <div class="due-label">{{ $currentPaid > 0 ? 'THIS INVOICE (BAL.)' : 'THIS INVOICE' }}</div>
                    <div class="due-val">{{ number_format($currentRemaining, 2) }}</div>
                </td>
                <td style="width: 32%; vertical-align: bottom;">
                    <div class="due-label">PREVIOUS BALANCE</div>
                    <div class="due-val">{{ number_format($prevTotal, 2) }}</div>
                </td>
                <td style="width: 38%; vertical-align: bottom;">
                    <div class="due-label">TOTAL AMOUNT DUE</div>
                    <div class="due-val-lg">{{ $currency }} {{ number_format($totalDue, 2) }}</div>
                </td>
            </tr>
        </table>
    </div>
</div>
