{{-- Nomination form: exactly the six SRS §9 fields; member details are read-only (§9.1). --}}
@php
    $rules = fn (string $key, $election, $contest = null) => \App\Support\Elections\ElectionRules::value($election, $key, $contest?->id);
    $words = fn ($text) => is_array($text) ? (($text[app()->getLocale()] ?? null) ?: ($text['en'] ?? null) ?: ($text['hi'] ?? null)) : null;
    $feeLabel = fn ($fee, $currency) => \App\Support\Money::isZero($fee) ? __('nominations.no_fee') : \App\Support\Money::format($fee, $currency);
@endphp

<x-layouts.member :title="__('nominations.create')">
    <h1 class="h4 mb-1">{{ __('nominations.create') }}</h1>
    <p class="text-secondary">{{ __('nominations.apply_intro') }}</p>

    <div class="row g-3">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('member.nominations.store') }}" enctype="multipart/form-data" novalidate data-confirm="{{ __('nominations.submit_confirm') }}">
                @csrf
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="election_id" class="form-label">{{ __('nominations.fields.election') }}</label>
                            <select id="election_id" name="election_id" data-election-select @class(['form-select', 'is-invalid' => $errors->has('election_id')])>
                                <option value="">{{ __('nominations.choose_election') }}</option>
                                @foreach ($elections as $election)
                                    <option value="{{ $election->id }}" @selected($typed('election_id', $elections->count() === 1 ? (string) $election->id : '') === (string) $election->id)>{{ $election->localized('name') }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="election_id" />
                        </div>

                        <div class="mb-3">
                            <label for="election_position_id" class="form-label">{{ __('nominations.fields.post') }}</label>
                            <select id="election_position_id" name="election_position_id" data-post-select="election_id" data-fee-target="nomination-fee" @class(['form-select', 'is-invalid' => $errors->has('election_position_id')])>
                                <option value="">{{ __('nominations.choose_post') }}</option>
                                @foreach ($elections as $election)
                                    @foreach ($election->positions as $contest)
                                        @php($fee = $feeLabel(\App\Support\Elections\NominationFee::for($election, $contest), $election->currency))
                                        <option value="{{ $contest->id }}" data-election="{{ $election->id }}" data-fee="{{ $fee }}" @selected($typed('election_position_id') === (string) $contest->id)>{{ $contest->position?->localized('name') }}{{ $elections->count() > 1 ? ' — '.$election->localized('name') : '' }} ({{ $fee }})</option>
                                    @endforeach
                                @endforeach
                            </select>
                            <x-field-error name="election_position_id" />
                        </div>

                        <div class="mb-3">
                            <label for="manifesto" class="form-label">{{ __('nominations.fields.manifesto') }}</label>
                            <textarea id="manifesto" name="manifesto" rows="10" @class(['form-control', 'is-invalid' => $errors->has('manifesto')])
                                      data-rich-text data-toolbar-label="{{ __('nominations.editor.toolbar') }}"
                                      data-labels="{{ json_encode(\Illuminate\Support\Arr::except(__('nominations.editor'), 'toolbar'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) }}">{{ \App\Support\Html\ManifestoHtml::fromInput($typed('manifesto')) }}</textarea>
                            <x-field-error name="manifesto" />
                        </div>

                        <div class="mb-3">
                            <label for="candidate_introduction" class="form-label">{{ __('nominations.fields.candidate_introduction') }}</label>
                            <textarea id="candidate_introduction" name="candidate_introduction" rows="4" maxlength="{{ (int) config('elections.nomination.introduction_max_characters') }}" @class(['form-control', 'is-invalid' => $errors->has('candidate_introduction')])>{{ $typed('candidate_introduction') }}</textarea>
                            <x-field-error name="candidate_introduction" />
                        </div>

                        <div class="mb-3">
                            <label for="documents" class="form-label">{{ __('nominations.fields.documents') }}</label>
                            <input id="documents" name="documents[]" type="file" multiple accept="{{ implode(',', $limits['mime_types'] ?? []) }}" aria-describedby="documents-help"
                                   @class(['form-control', 'is-invalid' => $errors->has('documents') || $errors->has('documents.*')])>
                            <div id="documents-help" class="form-text">{{ __('nominations.documents_help', ['files' => $limits['max_files'] ?? 0, 'kb' => $limits['max_kb'] ?? 0]) }}</div>
                            <x-field-error name="documents" />
                            @foreach ($errors->get('documents.*') as $messages)
                                @foreach ($messages as $message)
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @endforeach
                            @endforeach
                        </div>

                        <div class="mb-0">
                            <div class="form-label mb-1">{{ __('nominations.fields.fee') }}</div>
                            <div id="nomination-fee" class="fw-semibold" aria-live="polite">—</div>
                            <div class="form-text">{{ __('nominations.fee_after') }}</div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('nominations.submit') }}</button>
                    <a href="{{ route('member.nominations.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
                </div>
            </form>
        </div>

        <div class="col-xl-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.your_details') }}</div>
                <div class="card-body small">
                    <p class="text-secondary">{{ __('nominations.your_details_help') }}</p>
                    @if ($photo)
                        <img src="{{ route('member.application.documents.file', $photo) }}" alt="{{ __('nominations.details.photo') }}" class="border rounded mb-3" style="width: 6rem; height: 7.5rem; object-fit: cover;">
                    @endif
                    <dl class="mb-0">
                        @foreach ([
                            'name' => $member->full_name, 'membership_id' => $member->membership_id, 'mobile' => $member->user?->mobile, 'email' => $member->user?->email,
                            'address' => $member->address ? $member->address->address."\n".$member->address->pin_code : null, 'institution' => $member->institution_name,
                            'designation' => $member->designation?->code === 'other' && filled($member->designation_other) ? $member->designation_other : $member->designation?->localized('name'),
                        ] as $field => $value)
                            <dt class="fw-normal text-secondary">{{ __('nominations.details.'.$field) }}</dt>
                            <dd style="white-space: pre-line;">{{ filled($value) ? $value : '—' }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>

            @foreach ($elections as $election)
                @php($general = $words($rules('candidate_eligibility', $election)))
                @php($perPost = $election->positions->mapWithKeys(fn ($contest) => [(string) $contest->position?->localized('name') => $words($rules('candidate_eligibility', $election, $contest))])->filter())
                @if ($general || $perPost->isNotEmpty())
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">{{ __('nominations.eligibility') }}: {{ $election->localized('name') }}</div>
                        <div class="card-body small">
                            @if ($general)
                                <p style="white-space: pre-line;">{{ $general }}</p>
                            @endif
                            @foreach ($perPost as $post => $text)
                                <div class="fw-semibold">{{ $post }}</div>
                                <p style="white-space: pre-line;">{{ $text }}</p>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</x-layouts.member>
