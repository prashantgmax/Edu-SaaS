<x-layouts.admin :title="__('verification.title')">
    <h1 class="h4 mb-1">{{ __('verification.title') }}</h1>
    <p class="text-secondary small">{{ auth('admin')->user()->isSuperAdmin() ? __('verification.intro_super') : __('verification.intro_officer') }}</p>

    <form method="GET" action="{{ route('admin.verification.index') }}" class="row g-2 align-items-end mb-3" role="search">
        <div class="col-sm-6 col-lg-4">
            <label for="q" class="form-label small">{{ __('verification.search') }}</label>
            <input id="q" name="q" type="search" maxlength="150" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-sm-4 col-lg-3">
            <label for="status" class="form-label small">{{ __('membership.application.status') }}</label>
            <select id="status" name="status" class="form-select form-select-sm">
                <option value="">{{ __('verification.all_open') }}</option>
                @foreach ($statuses as $status)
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
                        <th scope="col">{{ __('verification.reference') }}</th>
                        <th scope="col">{{ __('verification.applicant') }}</th>
                        <th scope="col">{{ __('verification.submitted') }}</th>
                        <th scope="col">{{ __('membership.application.status') }}</th>
                        <th scope="col">{{ __('verification.officer') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        <tr>
                            <td class="font-monospace small">{{ $member->registration_reference }}</td>
                            <td>{{ $member->full_name }}</td>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($member->submitted_at) }}</td>
                            <td><span class="badge text-bg-light border">{{ $member->status->label() }}</span></td>
                            <td class="small">{{ ($officers[$member->id] ?? collect())->map(fn ($a) => $a->user?->name)->filter()->implode(', ') ?: __('verification.not_assigned') }}</td>
                            <td class="text-end"><a href="{{ route('admin.verification.show', $member) }}" class="btn btn-outline-primary btn-sm">{{ __('verification.open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('verification.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $members->links() }}</div>
</x-layouts.admin>
