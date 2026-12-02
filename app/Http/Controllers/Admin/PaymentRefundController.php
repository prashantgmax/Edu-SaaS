<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RefundRequest;
use App\Models\PaymentTransaction;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\RefundService;
use Illuminate\Http\RedirectResponse;

/**
 * Refund records (SRS §7; payments.refund_record). Recorded only (BD-11).
 */
class PaymentRefundController extends Controller
{
    public function store(RefundRequest $request, PaymentTransaction $transaction, RefundService $refunds): RedirectResponse
    {
        try {
            $refunds->record($transaction, $request->validated('amount'), $request->validated('reason'),
                $request->validated('gateway_refund_id'), $request->user());
        } catch (PaymentDenied $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.payments.show', $transaction)->with('status', __('payments.admin.refund_recorded'));
    }
}
