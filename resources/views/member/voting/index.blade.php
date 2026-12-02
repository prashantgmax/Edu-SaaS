{{-- My Voting (SRS §6, §11.2): participation only. The choice is never shown and cannot be. --}}
<x-layouts.member :title="__('member.menu.voting')">
    <h1 class="h4 mb-1">{{ __('member.menu.voting') }}</h1>
    <p class="text-secondary">{{ __('member.voting.intro') }}</p>

    @foreach ($toVote as $election)
        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>{{ __('voting.open_for_you', ['election' => $election->localized('name')]) }}<br><span class="small">{{ __('voting.until', ['time' => \App\Support\DateTimeDisplay::format($election->voting_ends_at)]) }}</span></span>
            <a href="{{ route('member.voting.show', $election->code) }}" class="btn btn-primary">{{ __('voting.vote_now') }}</a>
        </div>
    @endforeach

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($contests as $contest)
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <span>{{ $contest['election']->localized('name') }} — {{ $contest['position']->position?->localized('name') }}</span>
                    <span @class(['badge', 'text-bg-success' => $contest['voted'], 'text-bg-secondary' => ! $contest['voted']])>
                        {{ $contest['voted'] ? __('member.voting.voted') : __('member.voting.not_voted') }}
                    </span>
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('member.voting.empty') }}</li>
            @endforelse
        </ul>
    </div>

    <p class="small text-secondary mt-3">{{ __('member.voting.reference_note') }}</p>
</x-layouts.member>
