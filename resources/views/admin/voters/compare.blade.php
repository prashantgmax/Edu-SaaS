<x-layouts.admin :title="__('voters.compare.title')">
    <div class="mb-3">
        <a href="{{ route('admin.elections.voters.index', $election) }}" class="small">&larr; {{ __('voters.title') }} — {{ $election->localized('name') }}</a>
        <h1 class="h4 mt-2 mb-1">{{ __('voters.compare.heading', ['from' => $from->version_number, 'to' => $to->version_number]) }}</h1>
        <p class="small text-secondary mb-0">
            {{ __('voters.version') }} {{ $from->version_number }}: {{ __('voters.eligible') }} {{ $from->eligible_count }} ·
            {{ __('voters.version') }} {{ $to->version_number }}: {{ __('voters.eligible') }} {{ $to->eligible_count }}
        </p>
    </div>

    <div class="row g-3">
        @foreach (['added' => $added, 'removed' => $removed] as $side => $entries)
            <div class="col-lg-6">
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">{{ __('voters.compare.'.$side) }} ({{ $entries->total() }})</div>
                    <ul class="list-group list-group-flush small">
                        @forelse ($entries as $entry)
                            <li class="list-group-item"><span class="font-monospace">{{ $entry->snapshot_membership_id }}</span> {{ $entry->snapshot_member_name }}</li>
                        @empty
                            <li class="list-group-item text-secondary">{{ __('voters.compare.none') }}</li>
                        @endforelse
                    </ul>
                </div>
                <div class="mt-2">{{ $entries->links() }}</div>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
