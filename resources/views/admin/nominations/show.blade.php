@php
    $election = $nomination->election;
    $fee = (string) ($nomination->fee_amount ?? '0');
    $underReview = $nomination->status === \App\Enums\NominationStatus::UnderReview;
    $text = fn (?array $value): string => (string) (app()->getLocale() === 'hi' ? ($value['hi'] ?? $value['en'] ?? '') : ($value['en'] ?? $value['hi'] ?? ''));
@endphp

<x-layouts.admin :title="$nomination->nomination_id ?? __('nominations.review.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $nomination->snapshot_member_name }}</h1>
            <p class="mb-1">{{ $nomination->electionPosition?->position?->localized('name') }} · {{ $election->localized('name') }}</p>
            <span class="badge text-bg-primary">{{ $nomination->status->label() }}</span>
            @if ($nomination->nomination_id)
                <span class="badge text-bg-light border font-monospace">{{ $nomination->nomination_id }}</span>
            @endif
        </div>
        <a href="{{ route('admin.nominations.index', ['election' => $election->id]) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    @if ($open && ! $scrutinyOpen)
        <div class="alert alert-info small">
            {{ $election->status->reached(\App\Enums\ElectionStatus::WithdrawalPeriod) ? __('nominations.review.scrutiny_over') : __('nominations.review.before_scrutiny', ['time' => \App\Support\DateTimeDisplay::format($election->scrutiny_at)]) }}
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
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
                @can('viewDocuments', $nomination)
                    <ul class="list-group list-group-flush">
                        @forelse ($nomination->documents as $document)
                            <li class="list-group-item small"><a href="{{ route('admin.nominations.documents.show', [$nomination, $document->id]) }}" target="_blank" rel="noopener">{{ $document->fileUpload->original_name }}</a></li>
                        @empty
                            <li class="list-group-item small text-secondary">—</li>
                        @endforelse
                    </ul>
                @else
                    <div class="card-body small text-secondary">{{ __('nominations.review.documents_hidden') }}</div>
                @endcan
                <div class="card-body border-top small">
                    <span class="fw-semibold">{{ __('nominations.review.check') }}:</span>
                    @if ($check)
                        {{ ($check->new_value['in_order'] ?? null) === true ? __('nominations.review.check_in_order') : __('nominations.review.check_not_in_order') }}
                        <div class="text-secondary">{{ __('verification.reviewed_by', ['name' => $checkedBy, 'date' => \App\Support\DateTimeDisplay::format($check->created_at)]) }}{{ $check->reason ? ' — '.$check->reason : '' }}</div>
                    @else
                        {{ __('nominations.review.check_none') }}
                    @endif
                    @if ($underReview && $scrutinyOpen)
                        @can('review', $nomination)
                            <form method="POST" action="{{ route('admin.nominations.check', $nomination) }}" class="d-flex flex-wrap gap-2 mt-2">
                                @csrf
                                <label for="note" class="visually-hidden">{{ __('verification.note_optional') }}</label>
                                <input id="note" name="note" type="text" maxlength="1000" class="form-control form-control-sm" style="max-width: 18rem;" placeholder="{{ __('verification.note_optional') }}">
                                <button type="submit" name="in_order" value="1" class="btn btn-outline-success btn-sm">{{ __('nominations.review.mark_in_order') }}</button>
                                <button type="submit" name="in_order" value="0" class="btn btn-outline-danger btn-sm">{{ __('nominations.review.mark_not_in_order') }}</button>
                            </form>
                        @endcan
                    @endif
                </div>
            </div>
            @if ($criteria !== [])
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('nominations.review.election_criteria') }}</div>
                    @foreach ($criteria as $criterion)
                        <div class="card-body small" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $text($criterion) }}</div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.review.candidate') }}</div>
                <div class="card-body small">
                    @if ($nomination->snapshot_photo_file_upload_id)
                        <img src="{{ route('admin.nominations.photo', $nomination) }}" alt="{{ __('nominations.details.photo') }}" class="border rounded mb-3" style="width: 6rem; height: 7.5rem; object-fit: cover;">
                    @endif
                    <dl class="row mb-0">
                        @foreach (['name' => 'member_name', 'membership_id' => 'membership_id', 'mobile' => 'mobile', 'email' => 'email', 'address' => 'address', 'institution' => 'institution_name', 'designation' => 'designation'] as $label => $column)
                            <dt class="col-sm-5">{{ __('nominations.details.'.$label) }}</dt>
                            <dd class="col-sm-7" style="white-space: pre-line; overflow-wrap: anywhere;">{{ filled($nomination->{'snapshot_'.$column}) ? $nomination->{'snapshot_'.$column} : '—' }}</dd>
                        @endforeach
                        <dt class="col-sm-5">{{ __('nominations.review.fee') }}</dt>
                        <dd class="col-sm-7">{{ \App\Support\Money::isZero($fee) ? __('nominations.no_fee') : \App\Support\Money::format($fee, $nomination->currency).' — '.__($feeSettled ? 'nominations.review.fee_paid' : 'nominations.review.fee_open') }}</dd>
                    </dl>
                </div>
            </div>

            @if ($open)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('nominations.review.officers') }}</div>
                    <div class="card-body small">
                        @forelse ($assignments as $assignment)
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>{{ $assignment->user?->name }}</span>
                                @can('assignReviewer', $nomination)
                                    <form method="POST" action="{{ route('admin.nominations.unassign', [$nomination, $assignment]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('verification.unassign') }}</button>
                                    </form>
                                @endcan
                            </div>
                        @empty
                            <p class="text-secondary mb-2">{{ __('verification.not_assigned') }}</p>
                        @endforelse
                        @can('assignReviewer', $nomination)
                            @if ($eligibleOfficers->isEmpty())
                                <p class="text-secondary mb-0">{{ __('verification.no_officers') }}</p>
                            @else
                                <form method="POST" action="{{ route('admin.nominations.assign', $nomination) }}" class="d-flex gap-2">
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
                        @if ($nomination->status === \App\Enums\NominationStatus::Submitted && $scrutinyOpen)
                            @can('review', $nomination)
                                <form method="POST" action="{{ route('admin.nominations.start', $nomination) }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('nominations.review.start') }}</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>

                @if (auth('admin')->user()->can('approve', $nomination) || auth('admin')->user()->can('reject', $nomination))
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">{{ __('nominations.review.decision') }}</div>
                        <div class="card-body small">
                            <p class="text-secondary">{{ __('nominations.review.decision_final') }}</p>
                            @can('approve', $nomination)
                                @if ($blockers !== [])
                                    <p class="fw-semibold mb-1">{{ __('verification.blocked_title') }}</p>
                                    <ul>
                                        @foreach ($blockers as $key)
                                            <li>{{ __($key) }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <form method="POST" action="{{ route('admin.nominations.approve', $nomination) }}" data-confirm="{{ __('nominations.review.approve_confirm') }}" class="mb-3">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm" @disabled($blockers !== [])>{{ __('nominations.review.approve') }}</button>
                                </form>
                            @endcan
                            @can('reject', $nomination)
                                @if ($underReview && $scrutinyOpen)
                                    <form method="POST" action="{{ route('admin.nominations.reject', $nomination) }}" data-confirm="{{ __('nominations.review.reject_confirm') }}">
                                        @csrf
                                        <label for="reason" class="form-label">{{ __('verification.reason') }}</label>
                                        <textarea id="reason" name="reason" rows="3" maxlength="1000" required aria-describedby="reason-help"
                                                  @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                                        <div id="reason-help" class="form-text">{{ __('nominations.review.reason_help') }}</div>
                                        <x-field-error name="reason" />
                                        <button type="submit" class="btn btn-outline-danger btn-sm mt-2">{{ __('nominations.review.reject') }}</button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                    </div>
                @endif
            @endif

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.history') }}</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($nomination->statusHistory as $entry)
                        <li class="list-group-item">
                            {{ $entry->to_status->label() }} · {{ \App\Support\DateTimeDisplay::format($entry->changed_at) }}
                            @if ($entry->changedBy)
                                · {{ __('verification.by', ['name' => $entry->changedBy->name]) }}
                            @endif
                            @if ($entry->reason)
                                <div class="text-secondary" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $entry->reason }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-layouts.admin>
