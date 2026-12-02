{{-- Voting, step 4: confirmation references (SRS §11.1, C-14) — shown here only. The choice is never shown again. --}}
<x-layouts.member :title="__('voting.done.title')">
    <h1 class="h4 mb-1">{{ __('voting.done.title') }}</h1>
    <p class="mb-3">{{ $election->localized('name') }}</p>

    <div class="alert alert-success" role="status">{{ __('voting.done.recorded') }}</div>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ __('voting.done.references') }}</div>
        <ul class="list-group list-group-flush">
            @foreach ($contests as $contest)
                <li class="list-group-item">
                    <div class="small text-secondary">{{ $contest->position?->localized('name') }}</div>
                    <div class="font-monospace fs-5" style="overflow-wrap: anywhere;">{{ $receipt->references[$contest->id] }}</div>
                </li>
            @endforeach
        </ul>
    </div>
    <p class="text-secondary">{{ __('voting.done.note') }}</p>

    <div class="d-flex flex-wrap gap-2 d-print-none">
        <button type="button" class="btn btn-outline-secondary" data-print>{{ __('voting.done.print') }}</button>
        @if ($more)
            <a href="{{ route('member.voting.ballot', $election->code) }}" class="btn btn-primary">{{ __('voting.done.more') }}</a>
        @endif
        <form method="POST" action="{{ route('member.voting.leave', $election->code) }}">
            @csrf
            <button type="submit" class="btn btn-outline-primary">{{ __('voting.session.leave') }}</button>
        </form>
    </div>
</x-layouts.member>
