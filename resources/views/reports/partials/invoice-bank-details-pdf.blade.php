@php
    $bankDetail = array_key_exists('defaultBankDetail', get_defined_vars())
        ? $defaultBankDetail
        : app(\App\Services\BankDetailService::class)->defaultForCompany($company ?? null);
@endphp

@if ($bankDetail !== null && (bool) $bankDetail->is_default)
    <div class="bank-details-box">
        <p class="bank-details-eyebrow">Bank Details for Payment</p>
        <table class="bank-details-table">
            <tr>
                <td style="width: 50%; padding-right: 12px;">
                    <p class="bank-details-line"><span class="bank-details-label">Bank:</span> <strong>{{ $bankDetail->bank?->name ?? '—' }}</strong>@if ($bankDetail->bank?->code) <span class="muted">({{ $bankDetail->bank->code }})</span>@endif</p>
                    <p class="bank-details-line"><span class="bank-details-label">Branch:</span> <strong>{{ $bankDetail->branch?->name ?? '—' }}</strong></p>
                </td>
                <td style="width: 50%;">
                    <p class="bank-details-line"><span class="bank-details-label">Account Number:</span> <strong>{{ $bankDetail->account_number }}</strong></p>
                    <p class="bank-details-line"><span class="bank-details-label">Account Holder Name:</span> <strong>{{ $bankDetail->account_holder_name }}</strong></p>
                </td>
            </tr>
        </table>
        @if (! empty($documentNumber))
            <p class="bank-details-ref">Reference: {{ $documentNumber }}</p>
        @endif
    </div>
@endif
