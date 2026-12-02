{{-- Election Results and election history (SRS §12, §15): published results only. --}}
<x-layouts.public :title="__('election_results.public.title')">
    <h1 class="h3 mb-3">{{ __('election_results.public.title') }}</h1>

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($elections as $election)
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>
                        <a href="{{ route('results.show', $election->code) }}">{{ $election->localized('name') }}</a>
                        <span class="small text-secondary d-block">{{ __('election_results.public.declared', ['date' => \App\Support\DateTimeDisplay::format(\App\Support\Elections\ElectionResults::publishedAt($election))]) }}</span>
                    </span>
                    <span class="small text-secondary font-monospace">{{ $election->code }}</span>
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('election_results.public.empty') }}</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-3">{{ $elections->links() }}</div>
</x-layouts.public>
