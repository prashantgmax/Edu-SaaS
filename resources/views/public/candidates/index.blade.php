<x-layouts.public :title="__('candidates.public.title')">
    <h1 class="h3 mb-3">{{ __('candidates.public.title') }}</h1>

    @forelse ($elections as $election)
        <div class="card shadow-sm mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 mb-1">{{ $election->localized('name') }}</h2>
                    <span class="badge text-bg-light border">{{ $election->status->label() }}</span>
                    <span class="small text-secondary font-monospace">{{ $election->code }}</span>
                </div>
                <a href="{{ route('candidates.show', $election->code) }}" class="btn btn-outline-primary btn-sm">{{ __('candidates.public.view') }}</a>
            </div>
        </div>
    @empty
        <p class="text-secondary">{{ __('candidates.public.empty') }}</p>
    @endforelse

    <div class="mt-3">{{ $elections->links() }}</div>
</x-layouts.public>
