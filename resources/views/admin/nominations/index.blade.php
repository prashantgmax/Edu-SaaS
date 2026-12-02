@php($user = auth('admin')->user())
<x-layouts.admin :title="__('nominations.review.title')">
    <h1 class="h4 mb-1">{{ __('nominations.review.title') }}</h1>
    <p class="text-secondary small">{{ __('nominations.review.'.($user->isSuperAdmin() ? 'intro_super' : ($user->hasRole(\App\Models\Role::ELECTION_OFFICER) ? 'intro_officer' : 'intro_verifier'))) }}</p>

    <form method="GET" action="{{ route('admin.nominations.index') }}" class="row g-2 align-items-end mb-3" role="search">
        <div class="col-sm-6 col-lg-4">
            <label for="q" class="form-label small">{{ __('nominations.review.search') }}</label>
            <input id="q" name="q" type="search" maxlength="150" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-sm-6 col-lg-3">
            <label for="election" class="form-label small">{{ __('nominations.fields.election') }}</label>
            <select id="election" name="election" class="form-select form-select-sm">
                <option value="">{{ __('nominations.review.all_elections') }}</option>
                @foreach ($elections as $election)
                    <option value="{{ $election->id }}" @selected((int) ($filters['election'] ?? 0) === $election->id)>{{ $election->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-4 col-lg-3">
            <label for="status" class="form-label small">{{ __('nominations.status') }}</label>
            <select id="status" name="status" class="form-select form-select-sm">
                <option value="">{{ __('nominations.review.all_open') }}</option>
                @foreach (\App\Enums\NominationStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.search') }}</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('nominations.review.number') }}</th>
                        <th scope="col">{{ __('nominations.review.candidate') }}</th>
                        <th scope="col">{{ __('nominations.fields.election') }}</th>
                        <th scope="col">{{ __('nominations.review.submitted') }}</th>
                        <th scope="col">{{ __('nominations.status') }}</th>
                        <th scope="col">{{ __('nominations.review.officers') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($nominations as $nomination)
                        <tr>
                            <td class="font-monospace small">{{ $nomination->nomination_id ?? '—' }}</td>
                            <td>{{ $nomination->snapshot_member_name }}<div class="small text-secondary font-monospace">{{ $nomination->snapshot_membership_id }}</div></td>
                            <td class="small">{{ $nomination->electionPosition?->position?->localized('name') }}<div class="text-secondary">{{ $nomination->election?->localized('name') }}</div></td>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($nomination->submitted_at) ?: '—' }}</td>
                            <td><span class="badge text-bg-light border">{{ $nomination->status->label() }}</span></td>
                            <td class="small">{{ ($officers[$nomination->id] ?? collect())->map(fn ($a) => $a->user?->name)->filter()->implode(', ') ?: __('verification.not_assigned') }}</td>
                            <td class="text-end"><a href="{{ route('admin.nominations.show', $nomination) }}" class="btn btn-outline-primary btn-sm">{{ __('verification.open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">{{ __('nominations.review.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $nominations->links() }}</div>
</x-layouts.admin>
