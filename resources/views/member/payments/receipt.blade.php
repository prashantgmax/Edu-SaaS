<x-layouts.member :title="__('payments.receipt.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0">{{ __('payments.receipt.title') }}</h1>
        <div class="d-flex gap-2 d-print-none">
            <a href="{{ route('member.payments.receipt.pdf', $payment) }}" class="btn btn-outline-secondary btn-sm">{{ __('payments.member.download_pdf') }}</a>
        </div>
    </div>

    <div class="card shadow-sm" style="max-width: 40rem;">
        <div class="card-body">
            <p class="fw-semibold mb-3">{{ __('payments.receipt.issued_by') }}: {{ \App\Support\Organization::name() }}</p>
            <dl class="row mb-0">
                <dt class="col-sm-5">{{ __('payments.fields.receipt_number') }}</dt>
                <dd class="col-sm-7 font-monospace">{{ $receipt->receipt_number }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.date') }}</dt>
                <dd class="col-sm-7">{{ \App\Support\DateTimeDisplay::format($receipt->issued_at) }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.payer') }}</dt>
                <dd class="col-sm-7">{{ $receipt->payer_name }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.purpose') }}</dt>
                <dd class="col-sm-7">{{ __('payments.purposes.'.$receipt->purpose) }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.amount') }}</dt>
                <dd class="col-sm-7 fw-semibold">{{ \App\Support\Money::format((string) $receipt->amount, $receipt->currency) }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.reference') }}</dt>
                <dd class="col-sm-7 font-monospace small">{{ $payment->reference }}</dd>
                @if ($payment->gateway_payment_id)
                    <dt class="col-sm-5">{{ __('payments.fields.payment_id') }}</dt>
                    <dd class="col-sm-7 font-monospace small">{{ $payment->gateway_payment_id }}</dd>
                @endif
                <dt class="col-sm-5">{{ __('payments.fields.status') }}</dt>
                <dd class="col-sm-7">{{ $payment->status->label() }}</dd>
            </dl>
            <p class="small text-secondary mt-3 mb-0">{{ __('payments.receipt.no_tax') }} {{ __('payments.receipt.note') }}</p>
        </div>
    </div>
</x-layouts.member>
