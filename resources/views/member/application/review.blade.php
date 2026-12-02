@php
    $address = $member->address;
    $plan = $member->membershipPlan;
    $sessionBlockers = session('blockers', []);
    $shownBlockers = $blockers !== [] ? $blockers : $sessionBlockers;
    $designation = $member->designation?->code === 'other' && $member->designation_other
        ? $member->designation_other
        : $member->designation?->localized('name');
    $rows = [
        'full_name' => $member->full_name,
        'father_or_husband_name' => $member->father_or_husband_name,
        'date_of_birth' => $member->date_of_birth?->format((string) config('eams.formats.date', 'd-m-Y')),
        'gender' => $member->gender?->localized('name'),
        'mobile' => $user->mobile,
        'email' => $user->email,
        'address' => $address?->address,
        'pin_code' => $address?->pin_code,
        'education_qualification' => $member->educationQualification?->localized('name'),
        'profession' => $member->profession?->localized('name'),
        'institution_name' => $member->institution_name,
        'designation' => $designation,
        'experience_years' => $member->experience_years,
    ];
@endphp

<x-layouts.member :title="__('membership.application.review_title')">
    <h1 class="h4 mb-3">{{ __('membership.application.title') }}</h1>
    @include('member.application._steps', ['current' => 'review'])

    <p class="text-secondary">{{ __('membership.application.review_intro') }}</p>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ __('membership.application.steps.personal') }}</span>
            <a href="{{ route('member.application.personal') }}" class="small">{{ __('membership.application.edit') }}</a>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                @foreach ($rows as $field => $value)
                    <dt class="col-sm-4">{{ __('membership.fields.'.$field) }}</dt>
                    <dd class="col-sm-8" style="white-space: pre-line;">{{ ($value === null || $value === '') ? '—' : $value }}</dd>
                @endforeach
            </dl>
            @if ($address?->pin_code)
                <p class="small text-secondary mb-0">
                    @if ($pinMatches->count() === 1)
                        @php($pin = $pinMatches->first())
                        {{ __('membership.application.pin_found', ['place' => $pin->parent->label().', '.$pin->parent->parent->label()]) }}
                    @elseif ($pinMatches->count() > 1)
                        {{ __('membership.application.pin_multiple') }}
                    @else
                        {{ __('membership.application.pin_unknown_warning') }}
                    @endif
                </p>
            @endif
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ __('membership.application.steps.documents') }}</span>
            <a href="{{ route('member.application.documents') }}" class="small">{{ __('membership.application.edit') }}</a>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                @foreach (['profile_photo' => $photo, 'identity_proof' => $identity] as $field => $document)
                    <dt class="col-sm-4">{{ __('membership.fields.'.$field) }}</dt>
                    <dd class="col-sm-8">
                        @if ($document)
                            {{ $document->fileUpload->original_name }}
                            <a href="{{ route('member.application.documents.file', $document) }}" target="_blank" rel="noopener">
                                {{ str_starts_with($document->fileUpload->mime_type, 'image/') ? __('membership.upload.view') : __('membership.upload.download') }}
                            </a>
                        @else
                            —
                        @endif
                    </dd>
                @endforeach
            </dl>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ __('membership.application.steps.plan') }}</span>
            <a href="{{ route('member.application.plan') }}" class="small">{{ __('membership.application.edit') }}</a>
        </div>
        <div class="card-body">
            @if ($plan)
                <p class="mb-1 fw-semibold">{{ $plan->localized('name') }}</p>
                <p class="mb-1 small">
                    {{ __('membership.application.registration_fee') }}:
                    {{ $plan->requiresPayment(\App\Models\MembershipPlan::PURPOSE_REGISTRATION) ? \App\Support\Money::format($plan->feeFor(\App\Models\MembershipPlan::PURPOSE_REGISTRATION), $plan->currency) : __('membership.application.no_fee') }}
                </p>
                <p class="mb-0 small text-secondary">{{ __('membership.application.payment.'.$payment) }}</p>

                @if (in_array($payment, ['required', 'pending'], true) && $onlyPaymentLeft)
                    <div class="mt-3">
                        @if (! $paymentsAvailable)
                            <p class="small text-warning-emphasis mb-0">{{ __('payments.member.unavailable') }}</p>
                        @elseif ($openPayment && $openPayment->status === \App\Enums\PaymentStatus::Pending)
                            <form method="POST" action="{{ route('member.payments.check', $openPayment) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('payments.member.check_status') }}</button>
                            </form>
                        @elseif ($openPayment && $openPayment->gateway_order_id && $openPayment->expires_at?->isFuture())
                            <a href="{{ route('member.payments.checkout', $openPayment) }}" class="btn btn-success">{{ __('payments.member.continue_payment') }}</a>
                        @else
                            <p class="small mb-2">{{ __('payments.member.pay_intro') }}</p>
                            <form method="POST" action="{{ route('member.payments.registration') }}">
                                @csrf
                                <button type="submit" class="btn btn-success">
                                    {{ __('payments.member.pay_now', ['amount' => \App\Support\Money::format($plan->feeFor(\App\Models\MembershipPlan::PURPOSE_REGISTRATION), $plan->currency)]) }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            @else
                <p class="mb-0 text-secondary">—</p>
            @endif
        </div>
    </div>

    @if ($shownBlockers !== [])
        <div class="alert alert-warning" role="alert">
            <p class="mb-1 fw-semibold">{{ __('membership.application.cannot_submit') }}</p>
            <ul class="mb-0 small">
                @foreach ($shownBlockers as $key)
                    <li>{{ __($key) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('member.application.submit') }}" data-confirm="{{ __('membership.application.submit_confirm') }}">
        @csrf
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('member.application.plan') }}" class="btn btn-outline-secondary">{{ __('membership.application.back') }}</a>
            <button type="submit" class="btn btn-primary" @disabled($blockers !== [])>{{ __('membership.application.submit') }}</button>
        </div>
    </form>
</x-layouts.member>
