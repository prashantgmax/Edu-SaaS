{{-- Count, verification, decisions, approval and publication of one election's result (SRS §12). Numbers only. --}}
@php($user = auth('admin')->user())

<x-layouts.admin :title="__('election_results.title').' — '.$election->localized('name')">
    <div class="mb-3">
        <a href="{{ route('admin.elections.show', $election) }}" class="small">&larr; {{ $election->localized('name') }}</a>
        <h1 class="h4 mt-2 mb-1">{{ __('election_results.title') }}</h1>
        <span class="badge text-bg-primary">{{ $election->status->label() }}</span>
        <p class="text-secondary small mt-2 mb-0">{{ __('election_results.intro') }}</p>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            @forelse ($contests as $row)
                @php($contest = $row['contest'])
                @php($box = $boxes->get($contest->id))
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between gap-2">
                        <span class="fw-semibold">{{ $contest->position?->localized('name') }}</span>
                        <span class="small text-secondary">
                            {{ __('election_results.seats') }}: {{ $contest->seats }} ·
                            {{ __('election_results.votes_cast') }}: {{ $row['voted'] }}@if ($eligible > 0) / {{ $eligible }} ({{ \App\Support\Elections\ElectionResults::turnout($row['voted'], $eligible) }})@endif
                        </span>
                    </div>
                    @if ($box !== null)
                        <div @class(['card-body py-2 small border-bottom', 'text-danger' => $box['problems'] !== []])>
                            {{ __('election_results.box', ['ballots' => $box['ballots'], 'participations' => $box['participations'], 'sealed' => $box['sealed'] ?? '—']) }}
                            @foreach ($box['problems'] as $problem)
                                <span class="badge text-bg-danger">{{ __('election_results.problems.'.$problem) }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if ($row['results']->isNotEmpty())
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 align-middle">
                                <thead>
                                    <tr><th scope="col">{{ __('election_results.rank') }}</th><th scope="col">{{ __('election_results.candidate') }}</th><th scope="col" class="text-end">{{ __('election_results.votes') }}</th><th scope="col">{{ __('election_results.outcome') }}</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($row['results'] as $result)
                                        <tr>
                                            <td>{{ $result->rank }}</td>
                                            <td>{{ $result->candidate?->nomination?->snapshot_member_name }} <span class="small text-secondary font-monospace">{{ $result->candidate?->nomination?->snapshot_membership_id }}</span></td>
                                            <td class="text-end">{{ $result->votes }}</td>
                                            <td>
                                                @if ($result->is_winner)
                                                    <span class="badge text-bg-success">{{ __('election_results.winner') }}</span>
                                                @endif
                                                @if ($result->tie_status === \App\Models\ElectionResult::TIE_PENDING)
                                                    <span class="badge text-bg-warning">{{ __('election_results.pending') }}</span>
                                                @elseif ($result->tie_status === \App\Models\ElectionResult::TIE_RESOLVED)
                                                    <span class="badge text-bg-light border">{{ __('election_results.decided') }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if ($row['pending'] && $election->status === \App\Enums\ElectionStatus::Counting && $user->can('resolveTies', $election) && $requests[\App\Services\Results\ResolveTieAction::KEY] === null)
                        @php($group = $row['results']->where('tie_status', \App\Models\ElectionResult::TIE_PENDING))
                        @php($open = \App\Services\Results\ResultCalculator::openSeats($row['results']->map(fn ($r) => ['is_winner' => $r->is_winner, 'tie_status' => $r->tie_status])->all(), $contest->seats))
                        <form method="POST" action="{{ route('admin.elections.results.tie', $election) }}" class="card-body border-top small" data-confirm="{{ __('election_results.tie.confirm') }}">
                            @csrf
                            <input type="hidden" name="contest" value="{{ $contest->id }}">
                            <p class="fw-semibold mb-1">{{ __('election_results.tie.title') }}</p>
                            <p class="mb-2">{{ __('election_results.tie.intro', ['seats' => $open]) }}</p>
                            <p class="mb-2"><span class="text-secondary">{{ __('election_results.tie.rule') }}:</span> {{ filled($tieRule) ? $tieRule : __('election_results.tie.no_rule') }}</p>
                            <fieldset class="mb-2">
                                <legend class="small fw-semibold">{{ __('election_results.tie.elected') }}</legend>
                                @foreach ($group as $result)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="winners[]" value="{{ $result->candidate_id }}" id="w{{ $result->id }}">
                                        <label class="form-check-label" for="w{{ $result->id }}">{{ $result->candidate?->nomination?->snapshot_member_name }}</label>
                                    </div>
                                @endforeach
                            </fieldset>
                            @include('admin.elections._reason', ['id' => 'reason_tie_'.$contest->id])
                            <button type="submit" class="btn btn-warning btn-sm mt-2">{{ __('election_results.tie.request') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="card shadow-sm"><div class="card-body text-secondary">{{ __('election_results.not_yet') }}</div></div>
            @endforelse
        </div>

        <div class="col-xl-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('election_results.steps.title') }}</div>
                <ol class="list-group list-group-flush list-group-numbered small">
                    {{-- 1. Count --}}
                    <li class="list-group-item">
                        <span class="fw-semibold">{{ __('election_results.steps.count') }}</span>
                        @if ($countBlockers === [])
                            @can('countResults', $election)
                                <form method="POST" action="{{ route('admin.elections.results.count', $election) }}" class="mt-2" data-confirm="{{ __('election_results.count_confirm') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('election_results.count') }}</button>
                                </form>
                            @endcan
                        @elseif ($countBlockers !== ['election_results.blockers.counted'])
                            <div class="text-secondary">{{ __($countBlockers[0]) }}</div>
                        @else
                            <div class="text-success">{{ __('election_results.done') }}</div>
                        @endif
                    </li>
                    {{-- 2. Decisions --}}
                    <li class="list-group-item">
                        <span class="fw-semibold">{{ __('election_results.steps.decisions') }}</span>
                        <div @class(['text-warning-emphasis' => $pendingContests !== [], 'text-secondary' => $pendingContests === []])>
                            {{ $pendingContests === [] ? __('election_results.none_pending') : trans_choice('election_results.pending_count', count($pendingContests), ['count' => count($pendingContests)]) }}
                        </div>
                        @if ($requests[\App\Services\Results\ResolveTieAction::KEY])
                            <a href="{{ route('admin.approvals.show', $requests[\App\Services\Results\ResolveTieAction::KEY]) }}">{{ __('election_results.open_request') }}</a>
                        @endif
                    </li>
                    {{-- 3. Verification --}}
                    <li class="list-group-item">
                        <span class="fw-semibold">{{ __('election_results.steps.verify') }}</span>
                        <div class="text-secondary">{{ __('election_results.verify_note') }}</div>
                        @if ($verified)
                            <div class="text-success">{{ __('election_results.done') }}</div>
                        @endif
                        @if (in_array($election->status, [\App\Enums\ElectionStatus::Counting, \App\Enums\ElectionStatus::ResultPendingApproval], true))
                            @can('verifyResults', $election)
                                <form method="POST" action="{{ route('admin.elections.results.verify', $election) }}" class="mt-2">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('election_results.verify') }}</button>
                                </form>
                            @endcan
                        @endif
                    </li>
                    {{-- 4. Approval, 5. Publication --}}
                    @foreach (['approve' => [$approveBlockers, \App\Services\Results\ApproveResultAction::KEY, 'approveResults', $approved], 'publish' => [$publishBlockers, \App\Services\Results\PublishResultAction::KEY, 'publishResults', $election->status->reached(\App\Enums\ElectionStatus::ResultPublished)]] as $step => [$blockers, $key, $ability, $done])
                        <li class="list-group-item">
                            <span class="fw-semibold">{{ __('election_results.steps.'.$step) }}</span>
                            @if ($done)
                                <div class="text-success">{{ __('election_results.done') }}</div>
                            @elseif ($requests[$key])
                                <div><a href="{{ route('admin.approvals.show', $requests[$key]) }}">{{ __('election_results.open_request') }}</a></div>
                            @elseif ($blockers !== [])
                                <ul class="text-secondary mb-0 ps-3">
                                    @foreach ($blockers as $blocker)
                                        <li>{{ __($blocker) }}</li>
                                    @endforeach
                                </ul>
                            @elseif ($user->can($ability, $election))
                                <form method="POST" action="{{ route('admin.elections.results.'.$step, $election) }}" class="mt-2" data-confirm="{{ __('election_results.'.$step.'_confirm') }}">
                                    @csrf
                                    @include('admin.elections._reason', ['id' => 'reason_'.$step])
                                    <button type="submit" class="btn btn-primary btn-sm mt-2">{{ __('election_results.'.$step) }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if ($election->status->reached(\App\Enums\ElectionStatus::ResultPublished))
                    <div class="card-body border-top small"><a href="{{ route('results.show', $election->code) }}" target="_blank" rel="noopener">{{ __('election_results.public_page') }}</a></div>
                @endif
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('election_results.log.title') }}</div>
                <ul class="list-group list-group-flush small">
                    @forelse ($logs as $log)
                        <li class="list-group-item">
                            <div>{{ __('election_results.log.'.$log->action) }}@if ($log->action === 'verification') — {{ ($log->details['reproduced'] ?? false) ? __('election_results.log.reproduced') : __('election_results.log.not_reproduced') }}@endif</div>
                            <div class="text-secondary">{{ \App\Support\DateTimeDisplay::format($log->created_at) }}</div>
                            @if ($log->result_digest)
                                <div class="font-monospace text-secondary text-break" style="font-size: .75rem;">{{ $log->result_digest }}</div>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary">{{ __('election_results.log.empty') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-layouts.admin>
