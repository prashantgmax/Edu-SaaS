{{-- Public result of one election (SRS §12, §15). --}}
<x-layouts.public :title="__('election_results.public.title').' — '.$election->localized('name')">
    <h1 class="h3 mb-1">{{ __('election_results.public.title') }}</h1>
    <p class="mb-1">{{ $election->localized('name') }}</p>
    <p class="small text-secondary">
        <a href="{{ route('elections.show', $election->code) }}">{{ __('candidates.public.election') }}</a>
        @if ($eligible > 0) · {{ __('election_results.eligible', ['count' => $eligible]) }}@endif
    </p>

    @include('public.results._contests')

    @if ($pdf)
        <a href="{{ route('results.pdf', $election->code) }}" class="btn btn-outline-primary">{{ __('election_results.pdf') }}</a>
    @else
        <p class="small text-secondary">{{ __('election_results.pdf_unavailable') }}</p>
    @endif
</x-layouts.public>
