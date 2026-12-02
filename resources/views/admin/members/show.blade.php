<x-layouts.admin :title="$member->full_name ?? __('members.member')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $member->full_name }}</h1>
            <span class="badge text-bg-primary">{{ $member->status->label() }}</span>
            @if ($member->membership_id)
                <span class="badge text-bg-success font-monospace">{{ $member->membership_id }}</span>
            @endif
            <span class="small text-secondary font-monospace">{{ $member->registration_reference }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('edit', $member)
                @if ($member->status !== \App\Enums\MembershipStatus::Rejected)
                    <a href="{{ route('admin.members.edit', $member) }}" class="btn btn-outline-primary btn-sm">{{ __('members.correct') }}</a>
                @endif
            @endcan
            @can('viewQueue', \App\Models\Member::class)
                <a href="{{ route('admin.verification.show', $member) }}" class="btn btn-outline-secondary btn-sm">{{ __('members.verification') }}</a>
            @endcan
            <a href="{{ route('admin.members.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('members.profile') }}</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        @include('admin.members._profile')
                        <dt class="col-sm-5">{{ __('membership.application.plan') }}</dt>
                        <dd class="col-sm-7">{{ $member->membershipPlan?->localized('name') ?? '—' }}</dd>
                    </dl>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('members.periods') }}</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($member->memberships->sortByDesc('id') as $period)
                        <li class="list-group-item">
                            {{ __('members.period_types.'.$period->period_type) }} · {{ app()->getLocale() === 'hi' ? $period->plan_name_hi : $period->plan_name_en }}
                            · {{ $period->starts_on?->format((string) config('eams.formats.date')) }} – {{ $period->expires_on?->format((string) config('eams.formats.date')) ?? '—' }}
                            <span class="badge text-bg-light border">{{ __('members.period_status.'.$period->status) }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">—</li>
                    @endforelse
                </ul>
            </div>

            @if ($payments !== null)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('members.payments') }}</div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($payments as $payment)
                            <li class="list-group-item">
                                <a href="{{ route('admin.payments.show', $payment) }}" class="font-monospace">{{ $payment->reference }}</a>
                                · {{ __('payments.purposes.'.$payment->purpose) }}
                                · {{ \App\Support\Money::format((string) $payment->amount, $payment->currency) }}
                                · {{ \App\Support\DateTimeDisplay::format($payment->paid_at ?? $payment->created_at) }}
                                <span class="badge text-bg-light border">{{ $payment->status->label() }}</span>
                                @if ($payment->receipt)
                                    <span class="font-monospace">{{ $payment->receipt->receipt_number }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-secondary">{{ __('members.no_payments') }}</li>
                        @endforelse
                    </ul>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            @if ($member->status === \App\Enums\MembershipStatus::Approved)
                @can('suspend', $member)
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">{{ __('members.suspend') }}</div>
                        <div class="card-body small">
                            <p class="text-secondary">{{ __('members.card_note') }}</p>
                            <form method="POST" action="{{ route('admin.members.suspend', $member) }}" data-confirm="{{ __('members.suspend_confirm') }}">
                                @csrf
                                <label for="reason" class="form-label">{{ __('members.reason') }}</label>
                                <textarea id="reason" name="reason" rows="2" maxlength="1000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                                <x-field-error name="reason" />
                                <button type="submit" class="btn btn-outline-danger btn-sm mt-2">{{ __('members.suspend') }}</button>
                            </form>
                        </div>
                    </div>
                @endcan
            @elseif ($member->status === \App\Enums\MembershipStatus::Suspended)
                @can('reactivate', $member)
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">{{ __('members.reactivate') }}</div>
                        <div class="card-body small">
                            <form method="POST" action="{{ route('admin.members.reactivate', $member) }}" data-confirm="{{ __('members.reactivate_confirm') }}">
                                @csrf
                                <label for="reason" class="form-label">{{ __('members.reason') }}</label>
                                <textarea id="reason" name="reason" rows="2" maxlength="1000" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                                <x-field-error name="reason" />
                                <button type="submit" class="btn btn-success btn-sm mt-2">{{ __('members.reactivate') }}</button>
                            </form>
                        </div>
                    </div>
                @endcan
            @endif

            @include('admin.members._card')

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('verification.history') }}</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($history as $entry)
                        <li class="list-group-item">
                            {{ $entry->to_status->label() }} · {{ \App\Support\DateTimeDisplay::format($entry->changed_at) }}
                            @if ($entry->changedBy)
                                · {{ __('verification.by', ['name' => $entry->changedBy->name]) }}
                            @endif
                            @if ($entry->reason)
                                <div class="text-secondary">{{ $entry->reason }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-layouts.admin>
