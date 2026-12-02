{{-- My Nominations (SRS §6, §9). --}}
<x-layouts.member :title="__('member.menu.nominations')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0">{{ __('member.menu.nominations') }}</h1>
        @if ($canNominate)
            <a href="{{ route('member.nominations.create') }}" class="btn btn-primary btn-sm">{{ __('nominations.create') }}</a>
        @endif
    </div>

    @forelse ($nominations as $nomination)
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <h2 class="h6">
                    {{ $nomination->election?->localized('name') }} — {{ $nomination->electionPosition?->position?->localized('name') }}
                    <span class="badge text-bg-light border">{{ $nomination->status->label() }}</span>
                </h2>
                <dl class="row small mb-0">
                    <dt class="col-sm-3">{{ __('member.nominations.number') }}</dt>
                    <dd class="col-sm-9 font-monospace">{{ $nomination->nomination_id ?? '—' }}</dd>
                    <dt class="col-sm-3">{{ __('member.nominations.submitted') }}</dt>
                    <dd class="col-sm-9">{{ $nomination->submitted_at ? \App\Support\DateTimeDisplay::format($nomination->submitted_at) : '—' }}</dd>
                    @if ($nomination->rejection_reason)
                        <dt class="col-sm-3">{{ __('member.nominations.reason') }}</dt>
                        <dd class="col-sm-9">{{ $nomination->rejection_reason }}</dd>
                    @endif
                </dl>
                <a href="{{ route('member.nominations.show', $nomination) }}" class="btn btn-outline-primary btn-sm mt-2">{{ __('nominations.open') }}</a>
            </div>
        </div>
    @empty
        <div class="card shadow-sm"><div class="card-body text-secondary">{{ __('member.nominations.empty') }}</div></div>
    @endforelse
</x-layouts.member>
