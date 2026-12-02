{{-- Membership renewal (SRS §6, §7). The amount comes from the plan on the server. --}}
@php($open = $state === \App\Services\Membership\RenewalService::OPEN)
@php($fee = \App\Support\Money::format($plan->feeFor(\App\Models\MembershipPlan::PURPOSE_RENEWAL), $plan->currency))

<x-layouts.member :title="__('members.renewal.title')">
    <h1 class="h4 mb-3">{{ __('members.renewal.title') }}</h1>

    <div class="card shadow-sm" style="max-width: 36rem;">
        <div class="card-body">
            <dl class="row mb-3">
                <dt class="col-sm-5">{{ __('members.plan') }}</dt>
                <dd class="col-sm-7">{{ $plan->localized('name') }}</dd>
                <dt class="col-sm-5">{{ __('members.renewal.valid_until') }}</dt>
                <dd class="col-sm-7">{{ $period->expires_on?->format((string) config('eams.formats.date')) ?? '—' }}</dd>
                @if ($open && $feeDue)
                    <dt class="col-sm-5">{{ __('members.renewal.fee') }}</dt>
                    <dd class="col-sm-7 fw-semibold">{{ $fee }}</dd>
                @endif
            </dl>

            <p>{{ __('members.renewal.states.'.$state) }}</p>

            @if ($openPayment)
                <form method="POST" action="{{ route('member.payments.check', $openPayment) }}" class="mb-2">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('members.renewal.check') }}</button>
                </form>
            @endif

            @if ($open && $feeDue && ! $paymentsAvailable)
                <p class="text-secondary mb-0">{{ __('payments.member.unavailable') }}</p>
            @elseif ($open)
                <form method="POST" action="{{ route('member.renewal.store') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">
                        @if (! $feeDue)
                            {{ __('members.renewal.renew') }}
                        @elseif ($openPayment)
                            {{ __('members.renewal.continue') }}
                        @else
                            {{ __('members.renewal.pay', ['amount' => $fee]) }}
                        @endif
                    </button>
                </form>
            @endif
        </div>
    </div>
</x-layouts.member>
