<x-layouts.admin :title="__('payments.admin.report')">
    <h1 class="h4 mb-1">{{ __('payments.admin.report') }}</h1>
    <p class="text-secondary small">{{ __('payments.admin.report_intro') }}</p>

    <form method="GET" action="{{ route('admin.payments.report') }}" class="row g-2 align-items-end mb-3">
        <div class="col-auto">
            <label for="from" class="form-label small">{{ __('payments.admin.from') }}</label>
            <input id="from" name="from" type="date" value="{{ \App\Support\DateTimeDisplay::format($from, 'Y-m-d') }}"
                   @class(['form-control form-control-sm', 'is-invalid' => $errors->has('from')])>
        </div>
        <div class="col-auto">
            <label for="to" class="form-label small">{{ __('payments.admin.to') }}</label>
            <input id="to" name="to" type="date" value="{{ \App\Support\DateTimeDisplay::format($to, 'Y-m-d') }}"
                   @class(['form-control form-control-sm', 'is-invalid' => $errors->has('to')])>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('payments.admin.show') }}</button>
        </div>
    </form>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-lg-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="small text-secondary">{{ __('payments.admin.paid_total') }}</div>
                <div class="h5 mb-0">{{ \App\Support\Money::format($paidTotal) }}</div>
            </div></div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="card shadow-sm"><div class="card-body">
                <div class="small text-secondary">{{ __('payments.admin.refund_total') }}</div>
                <div class="h5 mb-0">{{ \App\Support\Money::format($refundTotal) }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('payments.fields.purpose') }}</th>
                        <th scope="col">{{ __('payments.fields.status') }}</th>
                        <th scope="col" class="text-end">{{ __('payments.admin.transactions') }}</th>
                        <th scope="col" class="text-end">{{ __('payments.admin.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td>{{ __('payments.purposes.'.$row->purpose) }}</td>
                            <td>{{ $row->status->label() }}</td>
                            <td class="text-end">{{ $row->transactions }}</td>
                            <td class="text-end">{{ \App\Support\Money::format(\App\Support\Money::normalize((string) $row->total)) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">{{ __('payments.admin.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.admin>
