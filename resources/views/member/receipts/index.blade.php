{{-- Receipts (SRS §6, §7). --}}
<x-layouts.member :title="__('member.menu.receipts')">
    <h1 class="h4 mb-3">{{ __('member.menu.receipts') }}</h1>

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($receipts as $receipt)
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <a href="{{ route('member.payments.receipt', $receipt->paymentTransaction) }}" class="font-monospace">{{ $receipt->receipt_number }}</a>
                        <div class="small text-secondary">
                            {{ __('payments.purposes.'.$receipt->purpose) }} · {{ \App\Support\Money::format((string) $receipt->amount, $receipt->currency) }}
                            · {{ \App\Support\DateTimeDisplay::format($receipt->issued_at) }}
                        </div>
                    </div>
                    <a href="{{ route('member.payments.receipt.pdf', $receipt->paymentTransaction) }}" class="btn btn-outline-secondary btn-sm">{{ __('payments.member.download_pdf') }}</a>
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('member.receipts.empty') }}</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-3">{{ $receipts->links() }}</div>
</x-layouts.member>
