<x-layouts.admin :title="__('payments.admin.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('payments.admin.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('payments.admin.intro') }}</p>
        </div>
        <a href="{{ route('admin.payments.report') }}" class="btn btn-outline-secondary btn-sm">{{ __('payments.admin.report') }}</a>
    </div>

    @if ($reviewCount > 0)
        <div class="alert alert-warning small">
            {{ __('payments.admin.review_notice', ['count' => $reviewCount]) }}
            <a href="{{ route('admin.payments.index', ['review' => 1]) }}">{{ __('payments.admin.filter_review') }}</a>
        </div>
    @endif

    <form method="GET" action="{{ route('admin.payments.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-sm-6 col-lg-3">
            <label for="q" class="form-label small">{{ __('payments.admin.search') }}</label>
            <input id="q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm">
        </div>
        <div class="col-sm-3 col-lg-2">
            <label for="status" class="form-label small">{{ __('payments.admin.filter_status') }}</label>
            <select id="status" name="status" class="form-select form-select-sm">
                <option value="">{{ __('payments.admin.all') }}</option>
                @foreach (\App\Enums\PaymentStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-3 col-lg-2">
            <label for="purpose" class="form-label small">{{ __('payments.admin.filter_purpose') }}</label>
            <select id="purpose" name="purpose" class="form-select form-select-sm">
                <option value="">{{ __('payments.admin.all') }}</option>
                @foreach (['registration_fee', 'renewal_fee', 'nomination_fee'] as $purpose)
                    <option value="{{ $purpose }}" @selected(($filters['purpose'] ?? '') === $purpose)>{{ __('payments.purposes.'.$purpose) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <div class="form-check">
                <input id="review" name="review" type="checkbox" value="1" class="form-check-input" @checked($filters['review'] ?? false)>
                <label for="review" class="form-check-label small">{{ __('payments.admin.filter_review') }}</label>
            </div>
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
                        <th scope="col">{{ __('payments.fields.date') }}</th>
                        <th scope="col">{{ __('payments.fields.reference') }}</th>
                        <th scope="col">{{ __('payments.fields.payer') }}</th>
                        <th scope="col">{{ __('payments.fields.purpose') }}</th>
                        <th scope="col" class="text-end">{{ __('payments.fields.amount') }}</th>
                        <th scope="col">{{ __('payments.fields.status') }}</th>
                        <th scope="col">{{ __('payments.fields.receipt') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $payment)
                        <tr>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($payment->created_at) }}</td>
                            <td class="font-monospace small">
                                <a href="{{ route('admin.payments.show', $payment) }}">{{ $payment->reference }}</a>
                                @if (($payment->metadata['review_required'] ?? false) === true)
                                    <span class="badge text-bg-warning">{{ __('payments.admin.needs_review') }}</span>
                                @endif
                            </td>
                            <td class="small">{{ $payment->user?->name }}</td>
                            <td class="small">{{ __('payments.purposes.'.$payment->purpose) }}</td>
                            <td class="text-end">{{ \App\Support\Money::format((string) $payment->amount, $payment->currency) }}</td>
                            <td><span class="badge text-bg-light border">{{ $payment->status->label() }}</span></td>
                            <td class="small">{{ $payment->receipt?->receipt_number ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">{{ __('payments.admin.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $transactions->links() }}</div>
</x-layouts.admin>
