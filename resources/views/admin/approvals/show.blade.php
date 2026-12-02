@php
    $title = \App\Services\Approvals\ApprovalActions::isKnown($approval->action_key) ? __('approvals.actions.'.$approval->action_key) : $approval->action_key;
    $format = fn ($value) => $value === null ? '—' : \App\Support\DateTimeDisplay::format($value);
@endphp

<x-layouts.admin :title="$title">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $title }}</h1>
            <span @class(['badge', 'text-bg-warning' => $pending, 'text-bg-light border' => ! $pending])>{{ __('approvals.statuses.'.$approval->status) }}</span>
        </div>
        <a href="{{ route('admin.approvals.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    @if ($overdue)
        <div class="alert alert-warning small">{{ __('approvals.overdue_note') }}</div>
    @elseif ($changes === null)
        <div class="alert alert-warning small">{{ __('approvals.unknown_note') }}</div>
    @elseif ($stale)
        <div class="alert alert-warning small">{{ __('approvals.stale_note') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-sm-4">{{ __('approvals.election') }}</dt>
                        <dd class="col-sm-8">{{ $approval->election?->localized('name') ?? '—' }}</dd>
                        <dt class="col-sm-4">{{ __('approvals.subject') }}</dt>
                        <dd class="col-sm-8">{{ $subjectLabel ?? __('approvals.subject_missing') }}</dd>
                        <dt class="col-sm-4">{{ __('approvals.requested_by') }}</dt>
                        <dd class="col-sm-8">{{ $approval->requestedBy?->name }}</dd>
                        <dt class="col-sm-4">{{ __('approvals.requested_at') }}</dt>
                        <dd class="col-sm-8">{{ $format($approval->requested_at) }}</dd>
                        <dt class="col-sm-4">{{ __('approvals.reason') }}</dt>
                        <dd class="col-sm-8" style="white-space: pre-line;">{{ $approval->reason }}</dd>
                        @if ($approval->expires_at)
                            <dt class="col-sm-4">{{ __('approvals.expires_at') }}</dt>
                            <dd class="col-sm-8">{{ $format($approval->expires_at) }}</dd>
                        @endif
                        @if ($approval->decided_at)
                            <dt class="col-sm-4">{{ __('approvals.decided_by') }}</dt>
                            <dd class="col-sm-8">{{ $approval->decidedBy?->name }}</dd>
                            <dt class="col-sm-4">{{ __('approvals.decided_at') }}</dt>
                            <dd class="col-sm-8">{{ $format($approval->decided_at) }}</dd>
                            <dt class="col-sm-4">{{ __('approvals.comment') }}</dt>
                            <dd class="col-sm-8" style="white-space: pre-line;">{{ $approval->decision_comment }}</dd>
                        @endif
                        @if ($approval->executed_at)
                            <dt class="col-sm-4">{{ __('approvals.executed_at') }}</dt>
                            <dd class="col-sm-8">{{ $format($approval->executed_at) }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('approvals.changes') }}</div>
                <div class="table-responsive">
                    <table class="table mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th scope="col"><span class="visually-hidden">{{ __('approvals.changes') }}</span></th>
                                <th scope="col">{{ __('approvals.before') }}</th>
                                <th scope="col">{{ __('approvals.after') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($changes ?? [] as $change)
                                <tr>
                                    <th scope="row">{{ $change['label'] }}</th>
                                    <td style="white-space: pre-line;">{{ $change['old'] ?? '—' }}</td>
                                    <td style="white-space: pre-line;">{{ $change['new'] ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-secondary">{{ __('approvals.no_changes') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if ($pending)
            <div class="col-lg-5">
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">{{ __('approvals.decision') }}</div>
                    <div class="card-body small">
                        @if ($approval->requested_by_user_id === auth('admin')->id())
                            <p class="mb-0">{{ __('approvals.own_note') }}</p>
                        @elsecan('decide', $approval)
                            @if ($changes === null)
                                <p class="mb-0">{{ __('approvals.unknown_note') }}</p>
                            @else
                                <form method="POST" action="{{ route('admin.approvals.approve', $approval) }}">
                                    @csrf
                                    <label for="comment" class="form-label">{{ __('approvals.comment') }}</label>
                                    <textarea id="comment" name="comment" rows="3" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('comment')])>{{ old('comment') }}</textarea>
                                    <x-field-error name="comment" />
                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button type="submit" class="btn btn-success btn-sm" data-confirm="{{ __('approvals.approve_confirm') }}" @disabled($stale || $overdue)>{{ __('approvals.approve') }}</button>
                                        <button type="submit" class="btn btn-outline-danger btn-sm" formaction="{{ route('admin.approvals.reject', $approval) }}" data-confirm="{{ __('approvals.reject_confirm') }}">{{ __('approvals.reject') }}</button>
                                    </div>
                                </form>
                            @endif
                        @else
                            <p class="mb-0">{{ __('approvals.not_allowed_note') }}</p>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-layouts.admin>
