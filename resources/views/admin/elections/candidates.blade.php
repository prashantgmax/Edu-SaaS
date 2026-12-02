@php
    $user = auth('admin')->user();
    $manual = $ballotOrder === \App\Services\Elections\PublishFinalCandidatesAction::MANUAL;
    $mayRequest = ! $published && $blockers === [] && $pendingRequest === null && $user->can('publishCandidates', $election);
    $place = fn (int $post, int $candidate): string => is_scalar($value = old("order.$post.$candidate")) ? (string) $value : '';
@endphp

<x-layouts.admin :title="__('candidates.title').' — '.$election->localized('name')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <a href="{{ route('admin.elections.show', $election) }}" class="small">&larr; {{ $election->localized('name') }}</a>
            <h1 class="h4 mt-2 mb-1">{{ __('candidates.title') }}</h1>
            <span class="badge text-bg-primary">{{ $election->status->label() }}</span>
            <p class="text-secondary small mt-2 mb-0">{{ __('candidates.intro') }}</p>
        </div>
        @can('viewAny', \App\Models\Nomination::class)
            <a href="{{ route('admin.nominations.index', ['election' => $election->id]) }}" class="btn btn-outline-primary btn-sm">{{ __('candidates.review_nominations') }}</a>
        @endcan
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            @foreach ($contests as $row)
                @php($contest = $row['contest'])
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between gap-2">
                        <span class="fw-semibold">{{ $contest->position?->localized('name') }}</span>
                        <span class="small text-secondary">{{ __('candidates.seats') }}: {{ $contest->seats }}</span>
                    </div>
                    <div class="card-body py-2 small border-bottom">
                        @foreach ($statuses as $status)
                            <span class="badge text-bg-light border fw-normal">{{ $status->label() }}: {{ $counts[$contest->id][$status->value] ?? 0 }}</span>
                        @endforeach
                    </div>
                    <ul class="list-group list-group-flush">
                        @forelse ($row['candidates'] as $i => $candidate)
                            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    @if ($published)
                                        <span class="text-secondary">{{ $i + 1 }}.</span>
                                    @endif
                                    <a href="{{ route('admin.nominations.show', $candidate->nomination_id) }}">{{ $candidate->nomination->snapshot_member_name }}</a>
                                    <span class="small text-secondary font-monospace">{{ $candidate->nomination->snapshot_membership_id }} · {{ $candidate->nomination->nomination_id }}</span>
                                    @if (\App\Support\Elections\CandidateList::isFlagged($candidate))
                                        <div class="small text-danger">{{ __('candidates.flags.membership', ['status' => (string) $candidate->member?->status->label()]) }}</div>
                                    @endif
                                </div>
                                @if ($manual && $mayRequest)
                                    <div>
                                        <label for="order_{{ $candidate->id }}" class="form-label small mb-1">{{ __('candidates.place') }}</label>
                                        <input id="order_{{ $candidate->id }}" form="publish-form" name="order[{{ $contest->id }}][{{ $candidate->id }}]" type="number" min="1" max="{{ $row['candidates']->count() }}" value="{{ $place($contest->id, $candidate->id) }}" required class="form-control form-control-sm" style="width: 6rem;">
                                    </div>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-secondary small">{{ __('candidates.none') }}</li>
                        @endforelse
                    </ul>
                    @if (! $inScrutiny && ($row['empty'] || $row['uncontested']))
                        <div class="card-body py-2 border-top small text-danger">{{ __('candidates.flags.'.($row['empty'] ? 'empty' : 'uncontested')) }}</div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="col-xl-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('candidates.scrutiny.title') }}</div>
                <div class="card-body small">
                    @if ($inScrutiny)
                        <p class="text-secondary">{{ __('candidates.scrutiny.intro') }}</p>
                        @if ($scrutinyBlockers !== [])
                            <p class="fw-semibold mb-1">{{ __('candidates.scrutiny.blocked') }}</p>
                            <ul class="mb-0">
                                @foreach ($scrutinyBlockers as $key)
                                    <li>{{ __($key) }}</li>
                                @endforeach
                            </ul>
                        @else
                            @can('completeScrutiny', $election)
                                <form method="POST" action="{{ route('admin.elections.scrutiny.complete', $election) }}" data-confirm="{{ __('candidates.scrutiny.confirm') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">{{ __('candidates.scrutiny.complete') }}</button>
                                </form>
                            @endcan
                        @endif
                    @elseif ($election->status !== \App\Enums\ElectionStatus::Draft)
                        <p class="mb-0">{{ __('candidates.scrutiny.done', ['time' => \App\Support\DateTimeDisplay::format($election->withdrawal_ends_at)]) }}</p>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('candidates.final.title') }}</div>
                <div class="card-body small">
                    @if ($published)
                        <p class="mb-2">{{ __('candidates.published') }}</p>
                        <a href="{{ route('candidates.show', $election->code) }}" target="_blank" rel="noopener">{{ __('candidates.public.title') }}</a>
                    @else
                        <p class="text-secondary">{{ __('candidates.final.intro') }}</p>
                        <p>{{ __('candidates.final.order', ['order' => __('elections.rules.ballot_orders.'.$ballotOrder)]) }}</p>
                        @if ($pendingRequest)
                            <div class="alert alert-info mb-0">
                                {{ __('candidates.final.pending') }}
                                @can('view', $pendingRequest)
                                    <a href="{{ route('admin.approvals.show', $pendingRequest) }}" class="alert-link">{{ __('candidates.final.open_request') }}</a>
                                @endcan
                            </div>
                        @elseif ($blockers !== [])
                            <p class="fw-semibold mb-1">{{ __('candidates.final.blocked') }}</p>
                            <ul class="mb-0">
                                @foreach ($blockers as $key)
                                    <li>{{ __($key) }}</li>
                                @endforeach
                            </ul>
                        @elseif ($mayRequest)
                            @if ($manual)
                                <p>{{ __('candidates.final.manual_help') }}</p>
                            @endif
                            <form id="publish-form" method="POST" action="{{ route('admin.elections.candidates.publish', $election) }}" data-confirm="{{ __('candidates.final.confirm') }}">
                                @csrf
                                <label for="reason" class="form-label">{{ __('approvals.reason') }}</label>
                                <textarea id="reason" name="reason" rows="2" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                                <x-field-error name="reason" />
                                <button type="submit" class="btn btn-primary btn-sm mt-2">{{ __('candidates.final.request') }}</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('elections.schedule') }}</div>
                <div class="card-body">
                    @include('elections._schedule')
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
