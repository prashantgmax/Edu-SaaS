{{-- Voting, step 3: confirmation screen (SRS §11.1). The choices are in this page only. --}}
<x-layouts.member :title="__('voting.confirm.title').' — '.$election->localized('name')">
    <h1 class="h4 mb-1">{{ __('voting.confirm.title') }}</h1>
    <p class="mb-2">{{ $election->localized('name') }}</p>
    @include('member.voting._timer')

    <div class="alert alert-warning">{{ __('voting.confirm.warning') }}</div>

    <dl class="card shadow-sm mb-3 p-0">
        @foreach ($chosen as $row)
            <div class="p-3 border-bottom">
                <dt class="small text-secondary fw-normal">{{ $row['contest']->position?->localized('name') }}</dt>
                <dd class="mb-0 mt-1">@include('member.voting._candidate', ['candidate' => $row['candidate']])</dd>
            </div>
        @endforeach
        @foreach ($skipped as $contest)
            <div class="p-3 border-bottom">
                <dt class="small text-secondary fw-normal">{{ $contest->position?->localized('name') }}</dt>
                <dd class="mb-0 mt-1 text-secondary">{{ __('voting.confirm.skipped') }}</dd>
            </div>
        @endforeach
    </dl>

    <form method="POST" action="{{ route('member.voting.cast', $election->code) }}" autocomplete="off" data-once>
        @csrf
        @foreach ($chosen as $row)
            <input type="hidden" name="choices[{{ $row['contest']->id }}]" value="{{ $row['candidate']->ballotOption->id }}">
        @endforeach
        <input type="hidden" name="confirmation" value="{{ $confirmation }}">
        <input type="hidden" name="padding" value="{{ \App\Services\Voting\Padding::random() }}">
        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-success btn-lg">{{ __('voting.confirm.submit') }}</button>
            <a href="{{ route('member.voting.ballot', $election->code) }}" class="btn btn-outline-secondary btn-lg">{{ __('voting.confirm.change') }}</a>
        </div>
        <p class="small text-secondary mt-2">{{ __('voting.confirm.change_note') }}</p>
    </form>
</x-layouts.member>
