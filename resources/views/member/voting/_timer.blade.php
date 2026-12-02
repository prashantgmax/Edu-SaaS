{{-- Voting session: time left, kept alive while it is used, the page is cleared when it ends. --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" data-voting-timer
     data-seconds="{{ $seconds }}" data-stay="{{ route('member.voting.stay', $election->code) }}" data-ended="{{ route('member.voting.show', [$election->code, 'ended' => 1]) }}"
     data-warning="{{ __('voting.session.warning') }}">
    <span class="small text-secondary">{{ __('voting.session.note', ['minutes' => (int) config('voting.idle_minutes', 5)]) }}</span>
    <form method="POST" action="{{ route('member.voting.leave', $election->code) }}">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('voting.session.leave') }}</button>
    </form>
    <div class="alert alert-warning w-100 mb-0" role="alert" data-voting-warning hidden></div>
</div>
