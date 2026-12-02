<x-layouts.member :title="__('payments.member.title')">
    <h1 class="h4 mb-1">{{ __('payments.member.title') }}</h1>
    <p class="text-secondary">{{ __('payments.member.intro') }}</p>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('payments.fields.date') }}</th>
                        <th scope="col">{{ __('payments.fields.purpose') }}</th>
                        <th scope="col" class="text-end">{{ __('payments.fields.amount') }}</th>
                        <th scope="col">{{ __('payments.fields.status') }}</th>
                        <th scope="col">{{ __('payments.fields.reference') }}</th>
                        <th scope="col">{{ __('payments.fields.receipt') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $payment)
                        <tr>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($payment->created_at) }}</td>
                            <td>{{ __('payments.purposes.'.$payment->purpose) }}</td>
                            <td class="text-end">{{ \App\Support\Money::format((string) $payment->amount, $payment->currency) }}</td>
                            <td><span class="badge text-bg-light border">{{ $payment->status->label() }}</span></td>
                            <td class="font-monospace small">{{ $payment->reference }}</td>
                            <td class="small">
                                @if ($payment->receipt)
                                    <a href="{{ route('member.payments.receipt', $payment) }}">{{ $payment->receipt->receipt_number }}</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('payments.member.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $transactions->links() }}</div>
</x-layouts.member>
