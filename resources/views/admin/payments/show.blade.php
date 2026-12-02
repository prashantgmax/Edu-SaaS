@php($title = __('payments.admin.detail_title', ['reference' => $transaction->reference]))

<x-layouts.admin :title="$title">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0 font-monospace">{{ $title }}</h1>
        <div class="d-flex flex-wrap gap-2">
            @if ($transaction->receipt)
                <a href="{{ route('admin.payments.receipt', $transaction) }}" class="btn btn-outline-secondary btn-sm">{{ __('payments.admin.download_receipt') }}</a>
            @endif
            @can('payments.reconcile')
                @if ($transaction->gateway_order_id)
                    <form method="POST" action="{{ route('admin.payments.reconcile', $transaction) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('payments.admin.reconcile') }}</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @if ($reviewRequired)
        <div class="alert alert-warning small">{{ __('payments.admin.needs_review') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-5">{{ __('payments.fields.status') }}</dt>
                        <dd class="col-sm-7"><span class="badge text-bg-light border">{{ $transaction->status->label() }}</span></dd>
                        <dt class="col-sm-5">{{ __('payments.fields.purpose') }}</dt>
                        <dd class="col-sm-7">{{ __('payments.purposes.'.$transaction->purpose) }}</dd>
                        <dt class="col-sm-5">{{ __('payments.fields.amount') }}</dt>
                        <dd class="col-sm-7">{{ \App\Support\Money::format((string) $transaction->amount, $transaction->currency) }}</dd>
                        <dt class="col-sm-5">{{ __('payments.fields.payer') }}</dt>
                        <dd class="col-sm-7">{{ $payerName }} <span class="text-secondary">({{ $transaction->user?->email }})</span></dd>
                        <dt class="col-sm-5">{{ __('payments.fields.date') }}</dt>
                        <dd class="col-sm-7">{{ \App\Support\DateTimeDisplay::format($transaction->created_at) }}</dd>
                        @if ($transaction->paid_at)
                            <dt class="col-sm-5">{{ __('payments.fields.paid_at') }}</dt>
                            <dd class="col-sm-7">{{ \App\Support\DateTimeDisplay::format($transaction->paid_at) }}</dd>
                        @endif
                        <dt class="col-sm-5">{{ __('payments.fields.expires_at') }}</dt>
                        <dd class="col-sm-7">{{ $transaction->expires_at ? \App\Support\DateTimeDisplay::format($transaction->expires_at) : '—' }}</dd>
                        <dt class="col-sm-5">{{ __('payments.fields.gateway') }}</dt>
                        <dd class="col-sm-7">{{ $transaction->gateway }}</dd>
                        <dt class="col-sm-5">{{ __('payments.fields.order_id') }}</dt>
                        <dd class="col-sm-7 font-monospace">{{ $transaction->gateway_order_id ?? '—' }}</dd>
                        <dt class="col-sm-5">{{ __('payments.fields.payment_id') }}</dt>
                        <dd class="col-sm-7 font-monospace">{{ $transaction->gateway_payment_id ?? '—' }}</dd>
                        @if ($transaction->failure_code)
                            <dt class="col-sm-5">{{ __('payments.admin.failure') }}</dt>
                            <dd class="col-sm-7">{{ $transaction->failure_code }} {{ $transaction->failure_reason ? '— '.$transaction->failure_reason : '' }}</dd>
                        @endif
                        <dt class="col-sm-5">{{ __('payments.fields.receipt_number') }}</dt>
                        <dd class="col-sm-7 font-monospace">{{ $transaction->receipt?->receipt_number ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('payments.admin.flags') }}</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($flags as $flag)
                        <li class="list-group-item">
                            {{ __('payments.admin.flag_reasons.'.($flag['reason'] ?? '')) }}
                            <span class="text-secondary">· {{ isset($flag['at']) ? \App\Support\DateTimeDisplay::format(\Illuminate\Support\Carbon::parse($flag['at'])) : '' }}</span>
                            @if (! empty($flag['payment_id']))
                                <span class="font-monospace">· {{ $flag['payment_id'] }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">—</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('payments.admin.refunds') }}</div>
                <div class="card-body small">
                    <p>{{ __('payments.admin.refunded_total') }}: {{ \App\Support\Money::format($refunded, $transaction->currency) }}</p>
                    @forelse ($transaction->refunds as $refund)
                        <p class="mb-2">
                            {{ \App\Support\Money::format((string) $refund->amount, $refund->currency) }} ·
                            {{ \App\Support\DateTimeDisplay::format($refund->created_at) }} ·
                            {{ __('payments.admin.recorded_by') }} {{ $refund->recordedBy?->name }}<br>
                            <span class="text-secondary">{{ $refund->reason }}</span>
                            @if ($refund->gateway_refund_id)
                                <span class="font-monospace">· {{ $refund->gateway_refund_id }}</span>
                            @endif
                        </p>
                    @empty
                        <p class="text-secondary">{{ __('payments.admin.no_refunds') }}</p>
                    @endforelse

                    @can('payments.refund_record')
                        @if (in_array($transaction->status, [\App\Enums\PaymentStatus::Paid, \App\Enums\PaymentStatus::PartiallyRefunded], true))
                            <hr>
                            <h2 class="h6">{{ __('payments.admin.record_refund') }}</h2>
                            <p class="text-secondary">{{ __('payments.admin.refund_intro') }}</p>
                            <form method="POST" action="{{ route('admin.payments.refunds.store', $transaction) }}" novalidate>
                                @csrf
                                <div class="mb-2">
                                    <label for="amount" class="form-label">{{ __('payments.admin.refund_amount') }} ({{ $transaction->currency }})</label>
                                    <input id="amount" name="amount" type="text" inputmode="decimal" maxlength="13" value="{{ old('amount') }}"
                                           @class(['form-control form-control-sm', 'is-invalid' => $errors->has('amount')])>
                                    <x-field-error name="amount" />
                                </div>
                                <div class="mb-2">
                                    <label for="reason" class="form-label">{{ __('payments.admin.refund_reason') }}</label>
                                    <textarea id="reason" name="reason" rows="2" maxlength="1000"
                                              @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                                    <x-field-error name="reason" />
                                </div>
                                <div class="mb-2">
                                    <label for="gateway_refund_id" class="form-label">{{ __('payments.admin.gateway_refund_id') }}</label>
                                    <input id="gateway_refund_id" name="gateway_refund_id" type="text" maxlength="100" value="{{ old('gateway_refund_id') }}"
                                           @class(['form-control form-control-sm font-monospace', 'is-invalid' => $errors->has('gateway_refund_id')])>
                                    <x-field-error name="gateway_refund_id" />
                                </div>
                                <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('payments.admin.record_refund') }}</button>
                            </form>
                        @endif
                    @endcan
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('payments.admin.webhooks') }}</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($transaction->webhooks as $webhook)
                        <li class="list-group-item">
                            <span class="font-monospace">{{ $webhook->event_type }}</span> ·
                            {{ __('payments.admin.received') }} {{ \App\Support\DateTimeDisplay::format($webhook->received_at) }}
                            @if ($webhook->processed_at)
                                · {{ __('payments.admin.processed') }}
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">{{ __('payments.admin.no_events') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-layouts.admin>
