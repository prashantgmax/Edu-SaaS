{{-- Two-person approval queue (SRS §14). Rows are limited to what this administrator may see. --}}
<x-layouts.admin :title="__('approvals.title')">
    <h1 class="h4 mb-1">{{ __('approvals.title') }}</h1>
    <p class="text-secondary small">{{ __('approvals.intro') }}</p>

    <form method="GET" action="{{ route('admin.approvals.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-sm-5 col-lg-3">
            <label for="status" class="form-label small">{{ __('approvals.status') }}</label>
            <select id="status" name="status" class="form-select form-select-sm">
                <option value="">{{ __('approvals.all') }}</option>
                @foreach (\App\Models\ApprovalRequest::statuses() as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ __('approvals.statuses.'.$status) }}</option>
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
                        <th scope="col">{{ __('approvals.action') }}</th>
                        <th scope="col">{{ __('approvals.election') }}</th>
                        <th scope="col">{{ __('approvals.requested_by') }}</th>
                        <th scope="col">{{ __('approvals.requested_at') }}</th>
                        <th scope="col">{{ __('approvals.status') }}</th>
                        <th scope="col"><span class="visually-hidden">{{ __('approvals.open') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $approval)
                        <tr>
                            <td>{{ \App\Services\Approvals\ApprovalActions::isKnown($approval->action_key) ? __('approvals.actions.'.$approval->action_key) : $approval->action_key }}</td>
                            <td class="small">{{ $approval->election?->localized('name') ?? '—' }}</td>
                            <td class="small">{{ $approval->requestedBy?->name }}</td>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($approval->requested_at) }}</td>
                            <td><span @class(['badge', 'text-bg-warning' => $approval->status === 'pending', 'text-bg-light border' => $approval->status !== 'pending'])>{{ __('approvals.statuses.'.$approval->status) }}</span></td>
                            <td class="text-end"><a href="{{ route('admin.approvals.show', $approval) }}" class="btn btn-outline-primary btn-sm">{{ __('approvals.open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('approvals.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $requests->links() }}</div>
</x-layouts.admin>
