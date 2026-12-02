{{-- Member list: one search box and a status filter (C-05). Rows are limited to what this administrator may see. --}}
<x-layouts.admin :title="__('members.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0">{{ __('members.title') }}</h1>
        <div class="d-flex flex-wrap gap-2">
            @can('members.import')
                <a href="{{ route('admin.members.import.create') }}" class="btn btn-outline-secondary btn-sm">{{ __('members.import.title') }}</a>
            @endcan
            @can('members.export')
                <a href="{{ route('admin.members.exports.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('members.export.title') }}</a>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('admin.members.index') }}" class="row g-2 align-items-end mb-3">
        @can('members.search')
            <div class="col-sm-7 col-lg-5">
                <label for="q" class="form-label small">{{ __('members.search') }}</label>
                <input id="q" name="q" type="search" maxlength="150" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm">
            </div>
        @endcan
        <div class="col-sm-3 col-lg-2">
            <label for="status" class="form-label small">{{ __('members.export.columns.status') }}</label>
            <select id="status" name="status" class="form-select form-select-sm">
                <option value="">{{ __('members.all') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('payments.admin.filter') }}</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('members.export.columns.full_name') }}</th>
                        <th scope="col">{{ __('members.export.columns.membership_id') }}</th>
                        <th scope="col">{{ __('members.export.columns.registration_reference') }}</th>
                        <th scope="col">{{ __('members.export.columns.mobile') }}</th>
                        <th scope="col">{{ __('members.export.columns.status') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('members.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        <tr>
                            <td>{{ $member->full_name }}</td>
                            <td class="font-monospace small">{{ $member->membership_id ?? '—' }}</td>
                            <td class="font-monospace small">{{ $member->registration_reference }}</td>
                            <td class="small">{{ $member->user?->mobile }}</td>
                            <td><span class="badge text-bg-light border">{{ $member->status->label() }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.members.show', $member) }}" class="btn btn-outline-primary btn-sm">{{ __('members.open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('members.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $members->links() }}</div>

    @can('members.export')
        <form method="POST" action="{{ route('admin.members.exports.store') }}" class="d-flex flex-wrap align-items-center gap-2 mt-3">
            @csrf
            <input type="hidden" name="q" value="{{ $filters['q'] ?? '' }}">
            <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
            <span class="small text-secondary">{{ __('members.export.button') }}</span>
            @foreach (\App\Services\Membership\MemberExportService::FORMATS as $format)
                <button type="submit" name="format" value="{{ $format }}" class="btn btn-outline-secondary btn-sm">{{ strtoupper($format) }}</button>
            @endforeach
        </form>
    @endcan
</x-layouts.admin>
