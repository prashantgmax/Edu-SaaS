{{-- Election Results (SRS §6): published results only, as on the public page. --}}
<x-layouts.member :title="__('member.menu.results')">
    <h1 class="h4 mb-3">{{ __('member.menu.results') }}</h1>

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($elections as $election)
                <li class="list-group-item">
                    <a href="{{ route('results.show', $election->code) }}">{{ $election->localized('name') }}</a>
                    <div class="small text-secondary">{{ __('election_results.public.declared', ['date' => \App\Support\DateTimeDisplay::format(\App\Support\Elections\ElectionResults::publishedAt($election))]) }}</div>
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('member.results.empty') }}</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-3">{{ $elections->links() }}</div>
</x-layouts.member>
