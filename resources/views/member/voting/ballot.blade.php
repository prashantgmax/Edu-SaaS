{{-- Voting, step 2: the ballot by post (SRS §11.1). Nothing is selected in advance and nothing is stored here. --}}
<x-layouts.member :title="__('voting.ballot.title').' — '.$election->localized('name')">
    <h1 class="h4 mb-1">{{ __('voting.ballot.title') }}</h1>
    <p class="mb-2">{{ $election->localized('name') }}</p>
    @include('member.voting._timer')
    <p class="text-secondary">{{ __('voting.ballot.intro') }}</p>

    <form method="POST" action="{{ route('member.voting.confirm', $election->code) }}" autocomplete="off">
        @csrf
        <input type="hidden" name="padding" value="{{ \App\Services\Voting\Padding::random() }}">
        @foreach ($contests as $row)
            @php($contest = $row['contest'])
            <fieldset class="card shadow-sm mb-3">
                <legend class="card-header bg-white h5 mb-0">{{ $contest->position?->localized('name') }}</legend>
                <div class="list-group list-group-flush" style="clear: both;">
                    @foreach ($row['candidates'] as $candidate)
                        <label class="list-group-item list-group-item-action d-flex gap-3 align-items-center py-3">
                            <input class="form-check-input border-secondary flex-shrink-0 m-0" type="radio" name="choices[{{ $contest->id }}]" value="{{ $candidate->ballotOption->id }}" style="width: 1.4rem; height: 1.4rem;">
                            @include('member.voting._candidate')
                        </label>
                    @endforeach
                    <label class="list-group-item list-group-item-action d-flex gap-3 align-items-center py-3 text-secondary">
                        <input class="form-check-input border-secondary flex-shrink-0 m-0" type="radio" name="choices[{{ $contest->id }}]" value="" checked style="width: 1.4rem; height: 1.4rem;">
                        <span>{{ __('voting.ballot.not_now') }}</span>
                    </label>
                </div>
            </fieldset>
        @endforeach

        <button type="submit" class="btn btn-primary btn-lg">{{ __('voting.ballot.continue') }}</button>
        <p class="small text-secondary mt-2">{{ __('voting.ballot.next') }}</p>
    </form>
</x-layouts.member>
