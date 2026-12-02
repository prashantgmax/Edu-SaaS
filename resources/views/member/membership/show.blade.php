{{-- My Membership (SRS §6). --}}
@php($date = (string) config('eams.formats.date', 'd-m-Y'))

<x-layouts.member :title="__('member.menu.membership')">
    <h1 class="h4 mb-3">{{ __('member.menu.membership') }}</h1>

    @if ($member === null)
        <p class="text-secondary">{{ __('member.membership.none') }}</p>
        <a href="{{ route('member.application.show') }}" class="btn btn-primary">{{ __('membership.application.start') }}</a>
    @else
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">{{ __('membership.application.status') }}</dt>
                    <dd class="col-sm-8"><span class="badge text-bg-primary">{{ $member->status->label() }}</span></dd>
                    @if ($member->membership_id)
                        <dt class="col-sm-4">{{ __('verification.membership_id') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $member->membership_id }}</dd>
                    @endif
                    @if ($member->registration_reference)
                        <dt class="col-sm-4">{{ __('membership.application.reference') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $member->registration_reference }}</dd>
                    @endif
                    <dt class="col-sm-4">{{ __('members.plan') }}</dt>
                    <dd class="col-sm-8">{{ $member->membershipPlan?->localized('name') ?? '—' }}</dd>
                </dl>
                <p class="text-secondary small mt-3 mb-0">{{ __('membership.application.status_notes.'.$member->status->value) }}</p>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ __('member.membership.periods') }}</div>
            <ul class="list-group list-group-flush">
                @forelse ($periods as $period)
                    <li class="list-group-item">
                        {{ app()->getLocale() === 'hi' ? $period->plan_name_hi : $period->plan_name_en }}
                        · {{ $period->starts_on->format($date) }} – {{ $period->expires_on?->format($date) ?? __('verification.no_expiry') }}
                        <span class="badge text-bg-light border">{{ __('members.period_status.'.$period->status) }}</span>
                    </li>
                @empty
                    <li class="list-group-item text-secondary">{{ __('member.membership.none') }}</li>
                @endforelse
            </ul>
        </div>

        <a href="{{ route('member.application.show') }}" class="btn btn-outline-secondary btn-sm">{{ __('membership.application.title') }}</a>
    @endif
</x-layouts.member>
