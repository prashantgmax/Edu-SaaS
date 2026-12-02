<x-layouts.public :title="$election->localized('name')">
    <h1 class="h3 mb-1">{{ $election->localized('name') }}</h1>
    <p>
        <span class="badge text-bg-light border">{{ $election->status->label() }}</span>
        <span class="small text-secondary font-monospace">{{ $election->code }}</span>
        <span class="small text-secondary">· {{ __('common.national_level') }}</span>
    </p>

    <div class="row g-3">
        <div class="col-lg-7">
            @foreach (['description', 'rules'] as $text)
                @if (filled($election->localized($text)))
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white fw-semibold">{{ __('elections.public.'.$text) }}</div>
                        <div class="card-body" style="white-space: pre-line; overflow-wrap: anywhere;">{{ $election->localized($text) }}</div>
                    </div>
                @endif
            @endforeach
        </div>
        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('elections.public.schedule') }}</div>
                <div class="card-body">
                    @include('elections._schedule')
                    <p class="small text-secondary mb-0 mt-2">{{ __('elections.public.time_note') }}</p>
                </div>
            </div>
            @if (\App\Support\Elections\CandidateList::isPublished($election))
                <a href="{{ route('candidates.show', $election->code) }}" class="btn btn-primary w-100 mb-3">{{ __('candidates.public.title') }}</a>
            @endif
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('elections.public.posts') }}</div>
                <ul class="list-group list-group-flush">
                    @foreach ($election->positions as $contest)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <span>{{ $contest->position?->localized('name') }}</span>
                            <span class="small text-secondary">{{ __('elections.positions.seats') }}: {{ $contest->seats }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-layouts.public>
