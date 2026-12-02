<x-layouts.member :title="__('membership.application.steps.plan')">
    <h1 class="h4 mb-3">{{ __('membership.application.title') }}</h1>
    @include('member.application._steps', ['current' => 'plan'])

    <p class="text-secondary">{{ __('membership.application.plan_intro') }}</p>

    @if ($locked)
        <div class="alert alert-info small">{{ __('membership.application.plan_locked_note') }}</div>
    @endif

    @if ($plans->isEmpty())
        <div class="alert alert-warning">{{ __('membership.application.plan_none') }}</div>
    @else
        <form method="POST" action="{{ route('member.application.plan.update') }}" novalidate>
            @csrf
            @method('PUT')
            <fieldset @disabled($locked)>
                <legend class="visually-hidden">{{ __('membership.application.plan') }}</legend>
                <div class="row g-3">
                    @foreach ($plans as $plan)
                        <div class="col-md-6">
                            <label class="card shadow-sm h-100" for="plan-{{ $plan->id }}">
                                <div class="card-body">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="membership_plan_id" id="plan-{{ $plan->id }}" value="{{ $plan->id }}"
                                               @checked((string) old('membership_plan_id', $member->membership_plan_id) === (string) $plan->id)>
                                        <span class="form-check-label fw-semibold">{{ $plan->localized('name') }}</span>
                                    </div>
                                    @if ($plan->localized('description'))
                                        <p class="small text-secondary mt-2 mb-2">{{ $plan->localized('description') }}</p>
                                    @endif
                                    <dl class="row small mb-0">
                                        @foreach ([\App\Models\MembershipPlan::PURPOSE_REGISTRATION => 'registration_fee', \App\Models\MembershipPlan::PURPOSE_RENEWAL => 'renewal_fee'] as $purpose => $label)
                                            <dt class="col-7">{{ __('membership.application.'.$label) }}</dt>
                                            <dd class="col-5 text-end">
                                                {{ $plan->requiresPayment($purpose) ? \App\Support\Money::format($plan->feeFor($purpose), $plan->currency) : __('membership.application.no_fee') }}
                                            </dd>
                                        @endforeach
                                        @if ($plan->validity_months)
                                            <dt class="col-7">{{ __('membership.application.validity') }}</dt>
                                            <dd class="col-5 text-end">{{ __('admin.plans.validity_value', ['count' => $plan->validity_months]) }}</dd>
                                        @endif
                                    </dl>
                                </div>
                            </label>
                        </div>
                    @endforeach
                </div>
                <x-field-error name="membership_plan_id" />
            </fieldset>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <a href="{{ route('member.application.documents') }}" class="btn btn-outline-secondary">{{ __('membership.application.back') }}</a>
                @if ($locked)
                    <a href="{{ route('member.application.review') }}" class="btn btn-primary">{{ __('membership.application.steps.review') }}</a>
                @else
                    <button type="submit" class="btn btn-primary">{{ __('membership.application.save_continue') }}</button>
                @endif
            </div>
        </form>
    @endif
</x-layouts.member>
