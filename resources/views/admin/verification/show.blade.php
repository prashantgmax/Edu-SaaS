@php
    $pending = $member->status === \App\Enums\MembershipStatus::PendingVerification;
@endphp

<x-layouts.admin :title="$member->registration_reference ?? __('verification.application')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1 font-monospace">{{ $member->registration_reference }}</h1>
            <span class="badge text-bg-primary">{{ $member->status->label() }}</span>
            @if ($member->membership_id)
                <span class="badge text-bg-success font-monospace">{{ $member->membership_id }}</span>
            @endif
        </div>
        <a href="{{ route('admin.verification.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    @if ($paymentNeedsReview)
        <div class="alert alert-warning small">{{ __('verification.payment_review') }}</div>
    @endif
    @if ($member->user?->mobile_verified_at === null)
        <div class="alert alert-warning small">{{ __('verification.mobile_unverified') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('verification.application') }}</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        @include('admin.members._profile')
                        <dt class="col-sm-5">{{ __('membership.application.plan') }}</dt>
                        <dd class="col-sm-7">{{ $member->membershipPlan?->localized('name') ?? '—' }}</dd>
                        <dt class="col-sm-5">{{ __('verification.payment') }}</dt>
                        <dd class="col-sm-7">{{ __('membership.application.payment.'.$payment) }}</dd>
                    </dl>
                </div>
            </div>

            @can('viewDocuments', $member)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('verification.documents') }}</div>
                    <ul class="list-group list-group-flush">
                        @foreach ($documents as $type => $document)
                            <li class="list-group-item small">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <span class="fw-semibold">{{ __('membership.fields.'.$type) }}</span>
                                        @if ($document)
                                            · <a href="{{ route('admin.members.documents.show', [$member, $document]) }}" target="_blank" rel="noopener">{{ $document->fileUpload->original_name }}</a>
                                            · <span class="badge text-bg-light border">{{ __('verification.review_status.'.$document->review_status) }}</span>
                                            @if ($document->reviewed_at)
                                                <div class="text-secondary">{{ __('verification.reviewed_by', ['name' => $document->reviewedBy?->name, 'date' => \App\Support\DateTimeDisplay::format($document->reviewed_at)]) }}{{ $document->review_note ? ' — '.$document->review_note : '' }}</div>
                                            @endif
                                        @else
                                            · <span class="text-secondary">{{ __('verification.document_missing') }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if ($document && $pending)
                                    @can('verify', $member)
                                        <form method="POST" action="{{ route('admin.verification.documents.review', [$member, $document]) }}" class="d-flex flex-wrap gap-2 mt-2">
                                            @csrf
                                            <label for="note-{{ $type }}" class="visually-hidden">{{ __('verification.note_optional') }}</label>
                                            <input id="note-{{ $type }}" name="note" type="text" maxlength="1000" class="form-control form-control-sm" style="max-width: 18rem;" placeholder="{{ __('verification.note_optional') }}">
                                            <button type="submit" name="verified" value="1" class="btn btn-outline-success btn-sm">{{ __('verification.mark_verified') }}</button>
                                            <button type="submit" name="verified" value="0" class="btn btn-outline-danger btn-sm">{{ __('verification.mark_not_accepted') }}</button>
                                        </form>
                                    @endcan
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endcan
        </div>

        <div class="col-lg-5">
            @if ($open)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('verification.officers') }}</div>
                    <div class="card-body small">
                        @forelse ($assignments as $assignment)
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>{{ $assignment->user?->name }}</span>
                                @can('assignVerifier', $member)
                                    <form method="POST" action="{{ route('admin.verification.unassign', [$member, $assignment]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('verification.unassign') }}</button>
                                    </form>
                                @endcan
                            </div>
                        @empty
                            <p class="text-secondary">{{ __('verification.not_assigned') }}</p>
                        @endforelse
                        @can('assignVerifier', $member)
                            @if ($eligibleOfficers->isEmpty())
                                <p class="text-secondary mb-0">{{ __('verification.no_officers') }}</p>
                            @else
                                <form method="POST" action="{{ route('admin.verification.assign', $member) }}" class="d-flex gap-2">
                                    @csrf
                                    <label for="user_id" class="visually-hidden">{{ __('verification.select_officer') }}</label>
                                    <select id="user_id" name="user_id" required class="form-select form-select-sm">
                                        <option value="">{{ __('verification.select_officer') }}</option>
                                        @foreach ($eligibleOfficers as $officer)
                                            <option value="{{ $officer->id }}">{{ $officer->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('verification.assign') }}</button>
                                </form>
                            @endif
                        @endcan
                        @if ($member->status === \App\Enums\MembershipStatus::Submitted)
                            @can('verify', $member)
                                <form method="POST" action="{{ route('admin.verification.start', $member) }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('verification.start') }}</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('verification.decision') }}</div>
                    <div class="card-body small">
                        @if ($blockers !== [])
                            <p class="fw-semibold mb-1">{{ __('verification.blocked_title') }}</p>
                            <ul>
                                @foreach ($blockers as $key)
                                    <li>{{ __($key) }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @can('approve', $member)
                            <form method="POST" action="{{ route('admin.verification.approve', $member) }}" data-confirm="{{ __('verification.approve_confirm') }}" class="mb-3">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm" @disabled($blockers !== [])>{{ __('verification.approve') }}</button>
                            </form>
                        @endcan
                        @can('reject', $member)
                            @if ($pending)
                                <form method="POST" action="{{ route('admin.verification.reject', $member) }}" data-confirm="{{ __('verification.reject_confirm') }}">
                                    @csrf
                                    <label for="reason" class="form-label">{{ __('verification.reason') }}</label>
                                    <textarea id="reason" name="reason" rows="3" maxlength="1000" aria-describedby="reason-help"
                                              @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                                    <div id="reason-help" class="form-text">{{ __('verification.reason_help') }}</div>
                                    <x-field-error name="reason" />
                                    <button type="submit" class="btn btn-outline-danger btn-sm mt-2">{{ __('verification.reject') }}</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                </div>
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
