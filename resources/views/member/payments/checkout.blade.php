{{--
    Checkout page. The payment provider's widget runs in the browser; it only
    returns signed ids, which the server verifies with the provider before
    anything is marked paid. No secret is ever sent to the browser.
--}}
<x-layouts.member :title="__('payments.member.checkout_title')">
    <h1 class="h4 mb-3">{{ __('payments.member.checkout_title') }}</h1>

    <div class="card shadow-sm" style="max-width: 36rem;">
        <div class="card-body">
            <dl class="row mb-3">
                <dt class="col-sm-5">{{ __('payments.fields.purpose') }}</dt>
                <dd class="col-sm-7">{{ __('payments.purposes.'.$payment->purpose) }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.amount') }}</dt>
                <dd class="col-sm-7 fw-semibold">{{ \App\Support\Money::format((string) $payment->amount, $payment->currency) }}</dd>
                <dt class="col-sm-5">{{ __('payments.fields.reference') }}</dt>
                <dd class="col-sm-7 font-monospace small">{{ $payment->reference }}</dd>
            </dl>

            <p class="small text-secondary">{{ __('payments.member.checkout_intro') }}</p>
            <p class="small text-secondary">{{ __('payments.member.checkout_expires', ['time' => \App\Support\DateTimeDisplay::format($payment->expires_at, 'time')]) }}</p>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary"
                        data-payment-checkout
                        data-script="{{ $script }}"
                        data-options="{{ json_encode($options, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) }}"
                        data-success-form="payment-success-form"
                        data-failure-form="payment-check-form">
                    {{ __('payments.member.open_checkout') }}
                </button>
                <a href="{{ route($payment->retryRoute()) }}" class="btn btn-outline-secondary">{{ __('payments.member.cancel') }}</a>
            </div>
            <p class="small text-secondary mt-3 mb-0">{{ __('payments.member.script_note') }}</p>
        </div>
    </div>

    {{-- Filled by the checkout widget's success handler; verified on the server. --}}
    <form id="payment-success-form" method="POST" action="{{ route('member.payments.callback', $payment) }}" class="d-none">
        @csrf
        <input type="hidden" name="razorpay_payment_id">
        <input type="hidden" name="razorpay_order_id">
        <input type="hidden" name="razorpay_signature">
    </form>

    {{-- On a reported failure: the server asks the provider what happened. --}}
    <form id="payment-check-form" method="POST" action="{{ route('member.payments.check', $payment) }}" class="d-none">
        @csrf
    </form>
</x-layouts.member>
