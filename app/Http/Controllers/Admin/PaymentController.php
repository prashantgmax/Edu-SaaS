<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Member\PaymentController as MemberPaymentController;
use App\Models\PaymentTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\PaymentService;
use App\Services\Payments\ReceiptService;
use App\Services\Payments\RefundService;
use App\Support\DateTimeDisplay;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Payment status, transaction history, reconciliation and reports for
 * administrators (SRS §7; payments.view / payments.reconcile).
 */
class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', array_column(PaymentStatus::cases(), 'value'))],
            'purpose' => ['nullable', 'string', 'in:registration_fee,renewal_fee,nomination_fee'],
            'review' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = PaymentTransaction::query()->with(['user', 'receipt'])->latest('id');

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['purpose'] ?? null)) {
            $query->where('purpose', $filters['purpose']);
        }
        if ((bool) ($filters['review'] ?? false)) {
            $query->where('metadata->review_required', true);
        }
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(fn (Builder $b) => $b->where('reference', $q)
                ->orWhere('gateway_order_id', $q)
                ->orWhere('gateway_payment_id', $q)
                ->orWhereHas('receipt', fn (Builder $r) => $r->where('receipt_number', $q)));
        }

        return view('admin.payments.index', [
            'transactions' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'reviewCount' => PaymentTransaction::query()->where('metadata->review_required', true)->count(),
        ]);
    }

    public function show(PaymentTransaction $transaction): View
    {
        $transaction->load(['user', 'receipt', 'refunds.recordedBy', 'webhooks' => fn ($q) => $q->latest('id')]);

        return view('admin.payments.show', [
            'transaction' => $transaction,
            'flags' => (array) (($transaction->metadata ?? [])['flags'] ?? []),
            'reviewRequired' => (bool) (($transaction->metadata ?? [])['review_required'] ?? false),
            'refunded' => RefundService::refundedTotal($transaction),
            'payerName' => ReceiptService::payerName($transaction),
        ]);
    }

    public function reconcile(Request $request, PaymentTransaction $transaction, PaymentService $payments, AuditLogger $audit): RedirectResponse
    {
        $before = $transaction->status->value;
        $result = $payments->reconcile($transaction);
        $after = $transaction->fresh()->status->value;

        $audit->record('payments', 'payment.reconciled', $transaction,
            old: ['status' => $before], new: ['status' => $after, 'result' => $result]);

        return back()->with($result === 'unavailable' ? 'error' : 'status', __('payments.admin.reconcile_'.$result));
    }

    public function receipt(PaymentTransaction $transaction, ReceiptService $receipts): Response
    {
        abort_if($transaction->receipt === null, 404);

        return MemberPaymentController::pdfResponse($receipts->pdf($transaction->receipt), $transaction->receipt->receipt_number);
    }

    /**
     * Payment report (SRS §7 "Payment Reports"): totals per purpose and
     * status for a date range (display timezone). Exports arrive in Phase 24.
     */
    public function report(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = DateTimeDisplay::fromDisplayInput(($data['from'] ?? now(DateTimeDisplay::timezone())->startOfMonth()->format('Y-m-d')).' 00:00');
        $to = DateTimeDisplay::fromDisplayInput(($data['to'] ?? now(DateTimeDisplay::timezone())->format('Y-m-d')).' 23:59')->addSeconds(59);

        $rows = PaymentTransaction::query()
            ->whereBetween('created_at', [$from, $to])
            ->select('purpose', 'status', DB::raw('count(*) as transactions'), DB::raw('sum(amount) as total'))
            ->groupBy('purpose', 'status')
            ->orderBy('purpose')
            ->orderBy('status')
            ->get();

        $refunds = (string) DB::table('payment_refunds')->whereBetween('created_at', [$from, $to])->sum('amount');
        $paid = (string) PaymentTransaction::query()->whereBetween('created_at', [$from, $to])
            ->whereIn('status', PaymentService::SETTLED)->sum('amount');

        return view('admin.payments.report', [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
            'paidTotal' => Money::normalize($paid === '' ? '0' : $paid),
            'refundTotal' => Money::normalize($refunds === '' ? '0' : $refunds),
        ]);
    }
}
