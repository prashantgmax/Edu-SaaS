{{--
    Payment receipt PDF (SRS §7 "Automatic Receipt Generation").
    ENGLISH ONLY until C-08: no Hindi text may be rendered here (DomPDF cannot
    shape Devanagari). A payer name in another script is not printed; the
    online receipt page shows it. No tax lines (BD-10).
--}}
<x-layouts.pdf :title="'Receipt '.$receipt->receipt_number">
    <h1>{{ $organization }}</h1>
    <h2>{{ __('payments.receipt.title', [], 'en') }}</h2>

    <table>
        <tbody>
            <tr><th style="width: 38%;">{{ __('payments.fields.receipt_number', [], 'en') }}</th><td>{{ $receipt->receipt_number }}</td></tr>
            <tr><th>{{ __('payments.fields.date', [], 'en') }}</th><td>{{ $issuedAt }}</td></tr>
            <tr>
                <th>{{ __('payments.fields.payer', [], 'en') }}</th>
                <td>
                    @if ($payerName !== null)
                        {{ $payerName }}
                    @else
                        <span class="muted">{{ __('payments.receipt.pdf_name_note', [], 'en') }}</span>
                    @endif
                </td>
            </tr>
            <tr><th>{{ __('payments.fields.purpose', [], 'en') }}</th><td>{{ $purpose }}</td></tr>
            <tr><th>{{ __('payments.fields.amount', [], 'en') }}</th><td>{{ $receipt->currency }} {{ $amount }}</td></tr>
            <tr><th>{{ __('payments.fields.reference', [], 'en') }}</th><td>{{ $transaction->reference }}</td></tr>
            @if ($transaction->gateway_payment_id)
                <tr><th>{{ __('payments.fields.payment_id', [], 'en') }}</th><td>{{ $transaction->gateway_payment_id }}</td></tr>
            @endif
        </tbody>
    </table>

    <p class="muted" style="margin-top: 12pt;">
        {{ __('payments.receipt.no_tax', [], 'en') }} {{ __('payments.receipt.note', [], 'en') }}
    </p>
</x-layouts.pdf>
