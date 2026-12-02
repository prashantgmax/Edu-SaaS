@php
    $fee = (string) ($nomination->fee_amount ?? '0');
    $amount = \App\Support\Money::isZero($fee) ? __('nominations.no_fee') : \App\Support\Money::format($fee, $nomination->currency);
    $waiting = $nomination->status === \App\Enums\NominationStatus::PaymentPending;
@endphp

<x-layouts.member :title="__('nominations.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $nomination->electionPosition?->position?->localized('name') }}</h1>
            <p class="mb-1">{{ $nomination->election?->localized('name') }}</p>
            <span class="badge text-bg-primary">{{ $nomination->status->label() }}</span>
            @if ($nomination->nomination_id)
                <span class="badge text-bg-light border font-monospace">{{ $nomination->nomination_id }}</span>
            @endif
        </div>
        <a href="{{ route('member.nominations.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    @if ($waiting)
        <div @class(['alert', 'alert-warning' => $mayPay, 'alert-danger' => ! $mayPay])>
            @if ($mayPay)
                <p>{{ __('nominations.payment_needed', ['amount' => $amount, 'time' => \App\Support\DateTimeDisplay::format($nomination->election->nomination_ends_at)]) }}</p>
                @if ($paymentsAvailable)
                    <form method="POST" action="{{ route('member.nominations.pay', $nomination) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">{{ $openPayment ? __('nominations.continue_payment') : __('nominations.pay', ['amount' => $amount]) }}</button>
                    </form>
                @else
                    <p class="mb-0">{{ __('payments.member.unavailable') }}</p>
                @endif
            @else
                <p class="mb-2">{{ __('nominations.payment_missed') }}</p>
            @endif
            @if ($openPayment)
                <form method="POST" action="{{ route('member.payments.check', $openPayment) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('nominations.check_payment') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($nomination->status === \App\Enums\NominationStatus::Rejected && filled($nomination->rejection_reason))
        <div class="alert alert-danger">
            <p class="fw-semibold mb-1">{{ __('nominations.rejected_reason') }}</p>
            <p class="mb-0" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $nomination->rejection_reason }}</p>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.fields.manifesto') }}</div>
                {{-- Sanitized when stored and again here (strict allow-list). --}}
                <div class="card-body" style="overflow-wrap: anywhere;">{!! \App\Support\Html\ManifestoHtml::clean($nomination->manifesto) !!}</div>
            </div>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.fields.candidate_introduction') }}</div>
                <div class="card-body" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $nomination->candidate_introduction }}</div>
            </div>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.fields.documents') }}</div>
                <ul class="list-group list-group-flush">
                    @forelse ($nomination->documents as $document)
                        <li class="list-group-item"><a href="{{ route('member.nominations.documents.show', [$nomination, $document]) }}" target="_blank" rel="noopener">{{ $document->fileUpload->original_name }}</a></li>
                    @empty
                        <li class="list-group-item text-secondary">—</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.your_details') }}</div>
                <div class="card-body small">
                    @if ($nomination->snapshot_photo_file_upload_id)
                        <img src="{{ route('member.nominations.photo', $nomination) }}" alt="{{ __('nominations.details.photo') }}" class="border rounded mb-3" style="width: 6rem; height: 7.5rem; object-fit: cover;">
                    @endif
                    <dl class="mb-0">
                        @foreach (['name' => 'member_name', 'membership_id' => 'membership_id', 'mobile' => 'mobile', 'email' => 'email', 'address' => 'address', 'institution' => 'institution_name', 'designation' => 'designation'] as $label => $column)
                            <dt class="fw-normal text-secondary">{{ __('nominations.details.'.$label) }}</dt>
                            <dd style="white-space: pre-line;">{{ filled($nomination->{'snapshot_'.$column}) ? $nomination->{'snapshot_'.$column} : '—' }}</dd>
                        @endforeach
                        <dt class="fw-normal text-secondary">{{ __('nominations.fields.fee') }}</dt>
                        <dd>{{ $amount }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.history') }}</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($nomination->statusHistory as $entry)
                        <li class="list-group-item">
                            {{ $entry->to_status->label() }} · {{ \App\Support\DateTimeDisplay::format($entry->changed_at) }}
                            @if ($entry->reason)
                                <div class="text-secondary">{{ $entry->reason }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    @if ($mayWithdraw)
        <div class="card border-danger-subtle shadow-sm mt-3">
            <div class="card-header bg-white fw-semibold">{{ __('nominations.withdraw.title') }}</div>
            <div class="card-body small">
                <p>{{ __('nominations.withdraw.intro', ['time' => \App\Support\DateTimeDisplay::format($nomination->election->withdrawal_ends_at)]) }}</p>
                <form method="POST" action="{{ route('member.nominations.withdraw', $nomination) }}" data-confirm="{{ __('nominations.withdraw.ask') }}" style="max-width: 32rem;">
                    @csrf
                    <label for="reason" class="form-label">{{ __('nominations.withdraw.reason') }}</label>
                    <textarea id="reason" name="reason" rows="2" maxlength="1000" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                    <x-field-error name="reason" />
                    <div class="form-check my-2">
                        <input id="confirm" name="confirm" type="checkbox" value="1" required @class(['form-check-input', 'is-invalid' => $errors->has('confirm')])>
                        <label for="confirm" class="form-check-label">{{ __('nominations.withdraw.confirm') }}</label>
                        <x-field-error name="confirm" />
                    </div>
                    <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('nominations.withdraw.submit') }}</button>
                </form>
            </div>
        </div>
    @endif
</x-layouts.member>
