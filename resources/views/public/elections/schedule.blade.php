<x-layouts.public :title="__('elections.public.schedule')">
    <h1 class="h3 mb-1">{{ __('elections.public.schedule') }}</h1>
    <p class="text-secondary small">{{ __('elections.public.time_note') }}</p>

    @forelse ($elections as $election)
        <div class="card shadow-sm mb-3" style="max-width: 44rem;">
            <div class="card-body">
                <h2 class="h5"><a href="{{ route('elections.show', $election->code) }}">{{ $election->localized('name') }}</a> <span class="badge text-bg-light border">{{ $election->status->label() }}</span></h2>
                @include('elections._schedule')
            </div>
        </div>
    @empty
        <p class="text-secondary">{{ __('elections.public.empty') }}</p>
    @endforelse
</x-layouts.public>
