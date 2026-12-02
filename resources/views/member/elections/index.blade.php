{{-- Available Elections (SRS §6). --}}
@php($range = fn ($from, $to) => $from === null && $to === null
    ? __('member.elections.not_set')
    : ($from === null ? '…' : \App\Support\DateTimeDisplay::format($from)).' – '.($to === null ? '…' : \App\Support\DateTimeDisplay::format($to)))

<x-layouts.member :title="__('member.menu.elections')">
    <h1 class="h4 mb-1">{{ __('member.menu.elections') }}</h1>
    <p class="text-secondary">{{ __('member.elections.intro') }}</p>

    @forelse ($elections as $election)
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h2 class="h6">{{ $election->localized('name') }} <span class="badge text-bg-light border">{{ $election->status->label() }}</span></h2>
                <dl class="row small mb-0">
                    <dt class="col-sm-3">{{ __('member.elections.code') }}</dt>
                    <dd class="col-sm-9 font-monospace">{{ $election->code }}</dd>
                    <dt class="col-sm-3">{{ __('member.elections.positions') }}</dt>
                    <dd class="col-sm-9">{{ $election->positions->map(fn ($contest) => $contest->position?->localized('name'))->filter()->implode(', ') ?: '—' }}</dd>
                    <dt class="col-sm-3">{{ __('member.elections.nominations') }}</dt>
                    <dd class="col-sm-9">{{ $range($election->nomination_starts_at, $election->nomination_ends_at) }}</dd>
                    <dt class="col-sm-3">{{ __('member.elections.voting') }}</dt>
                    <dd class="col-sm-9">{{ $range($election->voting_starts_at, $election->voting_ends_at) }}</dd>
                    @if ($ownVoterStatus !== null)
                        @php($own = $ownVoterStatus[$election->id] ?? null)
                        <dt class="col-sm-3">{{ __('voters.own.title') }}</dt>
                        <dd class="col-sm-9">
                            @if ($own === null)
                                {{ __('voters.own.not_published') }}
                            @elseif ($own['eligible'])
                                {{ __($own['final'] ? 'voters.own.eligible_final' : 'voters.own.eligible') }}
                            @elseif ($own['reason'] !== null)
                                {{ __('voters.own.excluded', ['reason' => __('voters.reasons.'.$own['reason'])]) }}
                            @else
                                {{ __('voters.own.not_listed') }}
                            @endif
                        </dd>
                    @endif
                </dl>
                @if (in_array($election->getKey(), $toVote, true))
                    <a href="{{ route('member.voting.show', $election->code) }}" class="btn btn-primary btn-sm mt-2">{{ __('voting.vote_now') }}</a>
                @endif
                @if (\App\Support\Elections\CandidateList::isPublished($election))
                    <a href="{{ route('candidates.show', $election->code) }}" class="btn btn-outline-primary btn-sm mt-2">{{ __('candidates.public.title') }}</a>
                @endif
                @if (in_array($election->getKey(), $mayNominateFor, true))
                    <a href="{{ route('member.nominations.create') }}" class="btn btn-outline-primary btn-sm mt-2">{{ __('nominations.apply') }}</a>
                @endif
            </div>
        </div>
    @empty
        <div class="card shadow-sm"><div class="card-body text-secondary">{{ __('member.elections.empty') }}</div></div>
    @endforelse

    <div class="mt-3">{{ $elections->links() }}</div>
</x-layouts.member>
