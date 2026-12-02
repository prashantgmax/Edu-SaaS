<x-layouts.admin :title="$election->localized('name')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <a href="{{ route('admin.elections.index') }}" class="small">&larr; {{ __('admin.common.back') }}</a>
            <h1 class="h4 mt-2 mb-1">{{ $election->localized('name') }}</h1>
            <span class="badge text-bg-primary">{{ $election->status->label() }}</span>
            <span class="text-secondary font-monospace small">{{ $election->code }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('update', $election)
                @if ($editable)
                    <a href="{{ route('admin.elections.edit', $election) }}" class="btn btn-outline-primary btn-sm">{{ __('elections.edit_title') }}</a>
                @endif
            @endcan
            @can('manageRules', $election)
                <a href="{{ route('admin.elections.rules.edit', $election) }}" class="btn btn-outline-primary btn-sm">{{ __('elections.rules.edit') }}</a>
            @endcan
            @if (! $draft && auth('admin')->user()->can('viewNominations', $election))
                <a href="{{ route('admin.elections.candidates', $election) }}" class="btn btn-outline-primary btn-sm">{{ __('candidates.title') }}</a>
            @endif
            @if (! $draft && auth('admin')->user()->can('viewVoters', $election))
                <a href="{{ route('admin.elections.voters.index', $election) }}" class="btn btn-outline-primary btn-sm">{{ __('voters.title') }}</a>
            @endif
            @if (! $draft && auth('admin')->user()->can('viewResults', $election))
                <a href="{{ route('admin.elections.results', $election) }}" class="btn btn-outline-primary btn-sm">{{ __('election_results.title') }}</a>
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('admin.elections.details') }}</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-5">{{ __('elections.fields.election_level_id') }}</dt>
                        <dd class="col-sm-7">{{ $election->electionLevel?->localized('name') }}</dd>
                        <dt class="col-sm-5">{{ __('admin.elections.scope') }}</dt>
                        <dd class="col-sm-7">{{ __('common.national_level') }}</dd>
                        @foreach (['name_en', 'name_hi', 'description_en', 'description_hi', 'rules_en', 'rules_hi'] as $field)
                            <dt class="col-sm-5">{{ __('elections.fields.'.$field) }}</dt>
                            <dd class="col-sm-7" style="white-space: pre-line; overflow-wrap: anywhere;">{{ filled($election->{$field}) ? $election->{$field} : '—' }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('elections.positions.title') }}</div>
                <ul class="list-group list-group-flush">
                    @forelse ($election->positions as $contest)
                        <li class="list-group-item">
                            <div class="fw-semibold">{{ $contest->position?->localized('name') }}</div>
                            @if (! $positionsLocked && auth('admin')->user()->can('managePositions', $election))
                                <div class="d-flex flex-wrap align-items-end gap-2 mt-2">
                                    <form method="POST" action="{{ route('admin.elections.positions.update', [$election, $contest]) }}" class="d-flex flex-wrap align-items-end gap-2">
                                        @csrf
                                        @method('PUT')
                                        @foreach (['seats' => 255, 'max_selections' => 255, 'sort_order' => 65535] as $field => $max)
                                            <div>
                                                <label for="{{ $field }}_{{ $contest->id }}" class="form-label small mb-1">{{ $field === 'sort_order' ? __('admin.common.sort_order') : __('elections.positions.'.$field) }}</label>
                                                <input id="{{ $field }}_{{ $contest->id }}" name="{{ $field }}" type="number" min="{{ $field === 'sort_order' ? 0 : 1 }}" max="{{ $max }}" value="{{ $contest->{$field} }}" class="form-control form-control-sm" style="width: 8rem;">
                                            </div>
                                        @endforeach
                                        <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('admin.common.save') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.elections.positions.destroy', [$election, $contest]) }}" data-confirm="{{ __('elections.positions.remove_confirm') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('elections.positions.remove') }}</button>
                                    </form>
                                </div>
                            @else
                                <div class="small text-secondary">{{ __('elections.positions.summary', ['seats' => $contest->seats, 'selections' => $contest->max_selections]) }}</div>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary small">{{ __('elections.positions.none') }}</li>
                    @endforelse
                </ul>
                @if ($positionsLocked)
                    <div class="card-body border-top small text-secondary">{{ __('elections.locked_part') }}</div>
                @else
                    @can('managePositions', $election)
                        <div class="card-body border-top">
                            @if ($availablePositions->isEmpty())
                                <p class="small text-secondary mb-0">{{ __('elections.positions.all_added') }}</p>
                            @else
                                <form method="POST" action="{{ route('admin.elections.positions.store', $election) }}" class="d-flex flex-wrap align-items-end gap-2" novalidate>
                                    @csrf
                                    <div>
                                        <label for="position_id" class="form-label small mb-1">{{ __('elections.positions.post') }}</label>
                                        <select id="position_id" name="position_id" @class(['form-select form-select-sm', 'is-invalid' => $errors->has('position_id')])>
                                            @foreach ($availablePositions as $position)
                                                <option value="{{ $position->id }}" @selected((string) old('position_id') === (string) $position->id)>{{ $position->localized('name') }}</option>
                                            @endforeach
                                        </select>
                                        <x-field-error name="position_id" />
                                    </div>
                                    @foreach (['seats' => '', 'max_selections' => 1, 'sort_order' => $election->positions->count() + 1] as $field => $default)
                                        <div>
                                            <label for="{{ $field }}" class="form-label small mb-1">{{ $field === 'sort_order' ? __('admin.common.sort_order') : __('elections.positions.'.$field) }}</label>
                                            <input id="{{ $field }}" name="{{ $field }}" type="number" min="{{ $field === 'sort_order' ? 0 : 1 }}" value="{{ old($field, $default) }}" style="width: 8rem;" @class(['form-control form-control-sm', 'is-invalid' => $errors->has($field)])>
                                            <x-field-error :name="$field" />
                                        </div>
                                    @endforeach
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('elections.positions.add') }}</button>
                                </form>
                            @endif
                        </div>
                    @endcan
                @endif
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('nominations.fees.title') }}</div>
                <div class="card-body small">
                    @if (! $feesLocked && auth('admin')->user()->can('update', $election))
                        <p class="text-secondary">{{ __('nominations.fees.help') }}</p>
                        <form method="POST" action="{{ route('admin.elections.fees', $election) }}" novalidate>
                            @csrf
                            @method('PUT')
                            <div class="row g-2 align-items-end">
                                <div class="col-sm-6 col-lg-4">
                                    <label for="fee" class="form-label">{{ __('nominations.fees.election') }} ({{ $election->currency }})</label>
                                    <input id="fee" name="fee" type="text" inputmode="decimal" maxlength="13" value="{{ old('fee', $election->nomination_fee) }}" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('fee')])>
                                    <x-field-error name="fee" />
                                </div>
                                @foreach ($election->positions as $contest)
                                    <div class="col-sm-6 col-lg-4">
                                        <label for="post_fee_{{ $contest->id }}" class="form-label">{{ __('nominations.fees.post', ['post' => (string) $contest->position?->localized('name')]) }}</label>
                                        <input id="post_fee_{{ $contest->id }}" name="posts[{{ $contest->id }}]" type="text" inputmode="decimal" maxlength="13" value="{{ old('posts.'.$contest->id, $contest->nomination_fee) }}" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('posts.'.$contest->id)])>
                                        <x-field-error :name="'posts.'.$contest->id" />
                                    </div>
                                @endforeach
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm mt-2">{{ __('admin.common.save') }}</button>
                        </form>
                    @else
                        <dl class="row mb-0">
                            @foreach ($election->positions as $contest)
                                @php($fee = \App\Support\Elections\NominationFee::for($election, $contest))
                                <dt class="col-sm-5">{{ $contest->position?->localized('name') }}</dt>
                                <dd class="col-sm-7">{{ $fee === null ? __('nominations.fees.undecided') : (\App\Support\Money::isZero($fee) ? __('nominations.no_fee') : \App\Support\Money::format($fee, $election->currency)) }}</dd>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('elections.rules.title') }}</div>
                <div class="card-body">
                    @include('admin.elections._rules')
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            @if ($draft)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('elections.publish.title') }}</div>
                    <div class="card-body small">
                        <p class="text-secondary">{{ __('elections.publish.intro') }}</p>
                        @if ($pendingRequest)
                            <div class="alert alert-info mb-0">
                                {{ __('elections.publish.pending') }}
                                @can('view', $pendingRequest)
                                    <a href="{{ route('admin.approvals.show', $pendingRequest) }}" class="alert-link">{{ __('elections.publish.open_request') }}</a>
                                @endcan
                            </div>
                        @elseif ($blockers !== [])
                            <p class="fw-semibold mb-1">{{ __('elections.publish.blocked') }}</p>
                            <ul class="mb-0">
                                @foreach ($blockers as $blocker)
                                    <li>{{ __($blocker['key'], array_map(fn ($value) => str_starts_with($value, 'elections.') ? __($value) : $value, $blocker['params'])) }}</li>
                                @endforeach
                            </ul>
                        @else
                            @can('publish', $election)
                                <form method="POST" action="{{ route('admin.elections.publish', $election) }}" data-confirm="{{ __('elections.publish.confirm') }}">
                                    @csrf
                                    <label for="reason" class="form-label">{{ __('approvals.reason') }}</label>
                                    <textarea id="reason" name="reason" rows="2" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                                    <x-field-error name="reason" />
                                    <button type="submit" class="btn btn-primary btn-sm mt-2">{{ __('elections.publish.request') }}</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
            @endif

            @if ($canAnnounce)
                @can('publish', $election)
                    <div class="card shadow-sm mb-3">
                        <div class="card-body small">
                            <p class="text-secondary">{{ __('elections.announce_note') }}</p>
                            <form method="POST" action="{{ route('admin.elections.announce', $election) }}" data-confirm="{{ __('elections.announce_confirm') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('elections.announce') }}</button>
                            </form>
                        </div>
                    </div>
                @endcan
            @endif

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('elections.schedule') }}</div>
                <div class="card-body">
                    @include('elections._schedule')
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('admin.officers.title') }}</div>
                <ul class="list-group list-group-flush">
                    @forelse ($officers as $assignment)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <div>{{ $assignment->user->name }}</div>
                                <div class="small text-secondary">{{ __('admin.officers.assigned_at') }}: {{ \App\Support\DateTimeDisplay::format($assignment->assigned_at) }}</div>
                            </div>
                            @can('assignOfficers', $election)
                                <form method="POST" action="{{ route('admin.elections.officers.destroy', [$election, $assignment]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('admin.officers.revoke') }}</button>
                                </form>
                            @endcan
                        </li>
                    @empty
                        <li class="list-group-item text-secondary small">{{ __('admin.officers.none') }}</li>
                    @endforelse
                </ul>

                @can('assignOfficers', $election)
                    <div class="card-body border-top">
                        @if ($eligibleOfficers->isEmpty())
                            <p class="small text-secondary mb-0">{{ __('admin.officers.no_eligible') }}</p>
                        @else
                            <form method="POST" action="{{ route('admin.elections.officers.store', $election) }}" class="row g-2">
                                @csrf
                                <div class="col-12">
                                    <label for="user_id" class="form-label small">{{ __('admin.officers.officer') }}</label>
                                    <select id="user_id" name="user_id" class="form-select form-select-sm" required>
                                        <option value="">{{ __('admin.officers.select_officer') }}</option>
                                        @foreach ($eligibleOfficers as $officer)
                                            <option value="{{ $officer->id }}">{{ $officer->name }} ({{ $officer->email }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label for="notes" class="form-label small">{{ __('admin.officers.notes') }}</label>
                                    <input id="notes" name="notes" type="text" maxlength="500" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('admin.officers.assign') }}</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endcan
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('elections.history') }}</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($election->statusHistory as $entry)
                        <li class="list-group-item">
                            {{ $entry->to_status->label() }} · {{ \App\Support\DateTimeDisplay::format($entry->changed_at) }}
                            · {{ $entry->changedBy ? __('verification.by', ['name' => $entry->changedBy->name]) : __('elections.by_schedule') }}
                            @if ($entry->reason)
                                <div class="text-secondary" style="white-space: pre-line;">{{ $entry->reason }}</div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-layouts.admin>
