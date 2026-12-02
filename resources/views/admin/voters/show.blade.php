@php
    $format = fn ($value): string => $value === null ? '—' : \App\Support\DateTimeDisplay::format($value);
    $text = fn (string $field): string => is_string(old($field)) ? old($field) : '';
@endphp

<x-layouts.admin :title="__('voters.title').' '.$version->version_number">
    <div class="mb-3">
        <a href="{{ route('admin.elections.voters.index', $election) }}" class="small">&larr; {{ __('voters.title') }} — {{ $election->localized('name') }}</a>
        <h1 class="h4 mt-2 mb-1">{{ __('voters.version') }} {{ $version->version_number }}</h1>
        <span @class(['badge', 'text-bg-success' => $version->status === 'frozen', 'text-bg-primary' => $version->status !== 'frozen'])>{{ __('voters.statuses.'.$version->status) }}</span>
        <span class="badge text-bg-light border">{{ __('voters.eligible') }}: {{ $version->eligible_count }}</span>
        <span class="badge text-bg-light border">{{ __('voters.excluded') }}: {{ $version->excluded_count }}</span>
    </div>

    @if ($flagged > 0)
        <div class="alert alert-warning small">
            {{ __('voters.no_longer_approved') }}: {{ $flagged }}
            <a href="{{ route('admin.elections.voters.show', [$election, $version, 'show' => 'flagged']) }}" class="alert-link">{{ __('voters.filter.show') }}</a>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <form method="GET" action="{{ route('admin.elections.voters.show', [$election, $version]) }}" class="row g-2 align-items-end mb-3" role="search">
                <div class="col-sm-5">
                    <label for="q" class="form-label small">{{ __('voters.filter.search') }}</label>
                    <input id="q" name="q" type="search" maxlength="150" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-sm-3">
                    <label for="show" class="form-label small">{{ __('voters.filter.show') }}</label>
                    <select id="show" name="show" class="form-select form-select-sm">
                        <option value="">{{ __('voters.filter.all') }}</option>
                        @foreach (['eligible' => 'voters.eligible', 'excluded' => 'voters.excluded', 'flagged' => 'voters.filter.flagged'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['show'] ?? '') === $value)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-3">
                    <label for="reason_filter" class="form-label small">{{ __('voters.reason') }}</label>
                    <select id="reason_filter" name="reason" class="form-select form-select-sm">
                        <option value="">{{ __('voters.filter.all') }}</option>
                        @foreach ($reasons as $reason => $count)
                            <option value="{{ $reason }}" @selected(($filters['reason'] ?? '') === $reason)>{{ __('voters.reasons.'.$reason) }} ({{ $count }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.search') }}</button>
                </div>
            </form>

            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">{{ __('voters.export.columns.membership_id') }}</th>
                                <th scope="col">{{ __('voters.export.columns.name') }}</th>
                                <th scope="col">{{ __('voters.export.columns.result') }}</th>
                                <th scope="col">{{ __('voters.reason') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($entries as $entry)
                                <tr>
                                    <td class="font-monospace">{{ $entry->snapshot_membership_id }}</td>
                                    <td>{{ $entry->snapshot_member_name }}</td>
                                    <td><span @class(['badge', 'text-bg-success' => $entry->is_eligible, 'text-bg-secondary' => ! $entry->is_eligible])>{{ __($entry->is_eligible ? 'voters.eligible' : 'voters.excluded') }}</span></td>
                                    <td>{{ $entry->exclusion_reason ? __('voters.reasons.'.$entry->exclusion_reason) : '' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">{{ __('voters.filter.empty') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3">{{ $entries->links() }}</div>
        </div>

        <div class="col-xl-4">
            @if ($pending)
                <div class="alert alert-info small">
                    {{ __('voters.pending') }}
                    @can('view', $pending)
                        <a href="{{ route('admin.approvals.show', $pending) }}" class="alert-link">{{ __('elections.publish.open_request') }}</a>
                    @endcan
                </div>
            @elseif ($step)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('voters.steps.'.$step.'.title') }}</div>
                    <div class="card-body small">
                        <p class="text-secondary">{{ __('voters.steps.'.$step.'.intro') }}</p>
                        @if ($blockers !== [])
                            <p class="fw-semibold mb-1">{{ __('voters.blocked') }}</p>
                            <ul class="mb-0">
                                @foreach ($blockers as $key)
                                    <li>{{ __($key) }}</li>
                                @endforeach
                            </ul>
                        @else
                            <form method="POST" action="{{ route('admin.elections.voters.step', [$election, $version, $step]) }}" data-confirm="{{ __('voters.steps.'.$step.'.confirm') }}">
                                @csrf
                                <label for="step_reason" class="form-label">{{ __('approvals.reason') }}</label>
                                <textarea id="step_reason" name="reason" rows="2" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ $text('reason') }}</textarea>
                                <x-field-error name="reason" />
                                <button type="submit" class="btn btn-primary btn-sm mt-2">{{ __('voters.steps.'.$step.'.request') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @elseif ($amendable)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('voters.amend.title') }}</div>
                    <div class="card-body small">
                        <p class="text-secondary">{{ __('voters.amend.intro') }}</p>
                        @if ($amendBlockers !== [])
                            <ul class="mb-0">
                                @foreach ($amendBlockers as $key)
                                    <li>{{ __($key) }}</li>
                                @endforeach
                            </ul>
                        @else
                            <form method="POST" action="{{ route('admin.elections.voters.amend', [$election, $version]) }}" data-confirm="{{ __('voters.amend.confirm') }}">
                                @csrf
                                @foreach (['add', 'remove'] as $field)
                                    <label for="{{ $field }}" class="form-label">{{ __('voters.amend.'.$field) }}</label>
                                    <textarea id="{{ $field }}" name="{{ $field }}" rows="2" maxlength="10000" aria-describedby="amend-help" @class(['form-control form-control-sm mb-2 font-monospace', 'is-invalid' => $errors->has($field)])>{{ $text($field) }}</textarea>
                                    <x-field-error :name="$field" />
                                @endforeach
                                <div id="amend-help" class="form-text mb-2">{{ __('voters.amend.help') }}</div>
                                <label for="amend_reason" class="form-label">{{ __('approvals.reason') }}</label>
                                <textarea id="amend_reason" name="reason" rows="2" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ $text('reason') }}</textarea>
                                <x-field-error name="reason" />
                                <button type="submit" class="btn btn-primary btn-sm mt-2">{{ __('voters.amend.request') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('voters.details') }}</div>
                <div class="card-body small">
                    <dl class="mb-0">
                        @foreach ($rules as $name => $value)
                            <dt class="fw-normal text-secondary">{{ $name }}</dt>
                            <dd>{{ $value }}</dd>
                        @endforeach
                        @if ($version->reason)
                            <dt class="fw-normal text-secondary">{{ __('voters.amendment') }}{{ $parent ? ' ('.__('voters.version').' '.$parent->version_number.')' : '' }}</dt>
                            <dd style="white-space: pre-line; overflow-wrap: anywhere;">{{ $version->reason }}</dd>
                        @endif
                        @foreach (['generated', 'approved', 'published', 'frozen'] as $event)
                            @if ($version->{$event.'_at'})
                                <dt class="fw-normal text-secondary">{{ __('voters.events.'.$event) }}</dt>
                                <dd>{{ $format($version->{$event.'_at'}) }} · {{ $people[$version->{$event.'_by_user_id'}] ?? '—' }}</dd>
                            @endif
                        @endforeach
                        <dt class="fw-normal text-secondary">{{ __('voters.content_hash') }}</dt>
                        <dd class="font-monospace mb-0" style="overflow-wrap: anywhere;">{{ $version->content_hash }}</dd>
                    </dl>
                </div>
            </div>

            @can('exportVoters', $election)
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('members.export.button') }}</div>
                    <div class="card-body small">
                        <form method="POST" action="{{ route('admin.elections.voters.export', [$election, $version]) }}" class="row g-2 align-items-end">
                            @csrf
                            <div class="col-6">
                                <label for="scope" class="form-label">{{ __('voters.export.scope') }}</label>
                                <select id="scope" name="scope" class="form-select form-select-sm">
                                    @foreach ($scopes as $scope)
                                        <option value="{{ $scope }}">{{ __('voters.export.scopes.'.$scope) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label for="format" class="form-label">{{ __('voters.export.format') }}</label>
                                <select id="format" name="format" class="form-select form-select-sm">
                                    @foreach ($formats as $fileFormat)
                                        <option value="{{ $fileFormat }}">{{ strtoupper($fileFormat) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('members.export.button') }}</button>
                            </div>
                        </form>
                        @if ($files->isNotEmpty())
                            <p class="text-secondary mt-3 mb-1">{{ __('members.export.intro') }}</p>
                            <ul class="mb-0">
                                @foreach ($files as $file)
                                    <li><a href="{{ route('admin.elections.voters.export.download', [$election, $version, $file->uuid]) }}">{{ $file->original_name }}</a> · {{ $format($file->created_at) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endcan

            @if ($others->isNotEmpty())
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">{{ __('voters.compare.title') }}</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($others as $other)
                            <li class="list-group-item"><a href="{{ route('admin.elections.voters.compare', [$election, $version, $other]) }}">{{ __('voters.version') }} {{ $other->version_number }} ({{ __('voters.statuses.'.$other->status) }})</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>
