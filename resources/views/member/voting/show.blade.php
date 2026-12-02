{{-- Voting, step 1: identity check — or why voting is not possible (SRS §11.1). --}}
<x-layouts.member :title="__('voting.title').' — '.$election->localized('name')">
    <h1 class="h4 mb-1">{{ __('voting.title') }}</h1>
    <p class="mb-3">{{ $election->localized('name') }}</p>

    @if ($obstacle === 'voting.errors.not_eligible')
        <div class="alert alert-warning">{{ __($obstacle) }}</div>
    @elseif ($obstacle === 'voting.errors.nothing_left')
        <div class="alert alert-success">{{ __('voting.all_voted') }}</div>
        <a href="{{ route('member.voting.index') }}" class="btn btn-outline-primary">{{ __('member.menu.voting') }}</a>
    @elseif ($obstacle !== null)
        <div class="alert alert-info">
            {{ __($obstacle) }}
            @if ($election->voting_starts_at?->isFuture())
                {{ __('voting.starts_at', ['time' => \App\Support\DateTimeDisplay::format($election->voting_starts_at)]) }}
            @elseif ($election->voting_ends_at !== null && ! $election->voting_ends_at->isFuture())
                {{ __('voting.ended_at', ['time' => \App\Support\DateTimeDisplay::format($election->voting_ends_at)]) }}
            @endif
        </div>
    @else
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <p class="mb-2">{{ __('voting.until', ['time' => \App\Support\DateTimeDisplay::format($election->voting_ends_at)]) }}</p>
                <ul class="small mb-0">
                    @foreach (['one_vote', 'secret', 'final', 'private_place'] as $rule)
                        <li>{{ __('voting.rules.'.$rule) }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        @if ($session !== null)
            <p>{{ __('voting.verified') }}</p>
            <a href="{{ route('member.voting.ballot', $election->code) }}" class="btn btn-primary btn-lg">{{ __('voting.to_ballot') }}</a>
        @else
            @if (request()->boolean('ended'))
                <div class="alert alert-info" role="status">{{ __('voting.errors.session') }}</div>
            @endif
            <div class="card shadow-sm" style="max-width: 30rem;">
                <div class="card-body">
                    <h2 class="h5">{{ __('voting.verify.title') }}</h2>
                    <p class="text-secondary small">{{ __('voting.verify.intro') }}</p>
                    @if ($destination !== null)
                        <p class="small">{{ __('voting.verify.sent_to', ['destination' => $destination]) }}</p>
                        <form method="POST" action="{{ route('member.voting.verify', $election->code) }}" novalidate autocomplete="off">
                            @csrf
                            <x-otp-field />
                            <button type="submit" class="btn btn-primary w-100">{{ __('voting.verify.submit') }}</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('member.voting.code', $election->code) }}" @class(['mt-3' => $destination !== null])>
                        @csrf
                        <button type="submit" @class(['btn', 'btn-primary w-100' => $destination === null, 'btn-link btn-sm px-0' => $destination !== null])>{{ __($destination === null ? 'voting.verify.send' : 'auth.otp.resend') }}</button>
                    </form>
                </div>
            </div>
        @endif
    @endif
</x-layouts.member>
