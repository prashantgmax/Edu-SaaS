<?php

namespace App\Http\Controllers\Member;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use App\Services\Payments\ReceiptService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Member payments (SRS §6 "Payment History, Receipts", §7). The browser
 * only starts checkout and hands back the gateway's signed ids; the server
 * decides whether anything is paid.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        return view('member.payments.index', [
            'transactions' => PaymentTransaction::query()
                ->where('user_id', $this->user($request)->getKey())
                ->with('receipt')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function startRegistration(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $member = MembershipApplicationService::forUser($user);
        if ($member === null) {
            return redirect()->route('member.application.show');
        }

        try {
            $transaction = $this->payments->startRegistrationPayment($member, $user);
        } catch (PaymentDenied $e) {
            return redirect()->route('member.application.review')->with('error', $e->userMessage());
        }

        return redirect()->route('member.payments.checkout', $transaction);
    }

    public function checkout(Request $request, PaymentTransaction $payment): View|RedirectResponse
    {
        $this->authorizeOwner($request, $payment);

        if ($payment->status !== PaymentStatus::Created || $payment->gateway_order_id === null) {
            return $this->afterPayment($payment, $this->messageFor($payment->status));
        }

        if ($payment->expires_at?->isPast()) {
            return redirect()->route($payment->retryRoute())->with('error', __('payments.errors.expired'));
        }

        return view('member.payments.checkout', [
            'payment' => $payment,
            'options' => $this->payments->checkoutOptions($payment),
            'script' => $this->payments->gateway()->checkoutScriptUrl(),
        ]);
    }

    public function callback(Request $request, PaymentTransaction $payment): RedirectResponse
    {
        $this->authorizeOwner($request, $payment);

        $data = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:100'],
            'razorpay_order_id' => ['required', 'string', 'max:100'],
            'razorpay_signature' => ['required', 'string', 'max:200'],
        ]);

        $outcome = $this->payments->handleCallback($payment, $this->user($request),
            $data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']);

        return match ($outcome) {
            'invalid' => redirect()->route($payment->retryRoute())->with('error', __('payments.messages.invalid')),
            default => $this->afterPayment($payment->fresh(), $this->messageFor($payment->fresh()->status)),
        };
    }

    /**
     * The checkout reported a problem: ask the gateway what really happened.
     */
    public function check(Request $request, PaymentTransaction $payment): RedirectResponse
    {
        $this->authorizeOwner($request, $payment);

        $this->payments->reconcile($payment);

        return $this->afterPayment($payment->fresh(), $this->messageFor($payment->fresh()->status));
    }

    public function receipt(Request $request, PaymentTransaction $payment): View
    {
        $this->authorizeOwner($request, $payment);
        abort_if($payment->receipt === null, 404);

        return view('member.payments.receipt', ['payment' => $payment, 'receipt' => $payment->receipt]);
    }

    public function receiptPdf(Request $request, PaymentTransaction $payment, ReceiptService $receipts): Response
    {
        $this->authorizeOwner($request, $payment);
        abort_if($payment->receipt === null, 404);

        return self::pdfResponse($receipts->pdf($payment->receipt), $payment->receipt->receipt_number);
    }

    public static function pdfResponse(string $bytes, string $receiptNumber): Response
    {
        $name = 'receipt-'.preg_replace('/[^A-Za-z0-9-]/', '', $receiptNumber).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Other people's payments do not exist for this member (404, not 403).
     */
    private function authorizeOwner(Request $request, PaymentTransaction $payment): void
    {
        abort_unless($payment->user_id === $this->user($request)->getKey(), 404);
    }

    private function messageFor(PaymentStatus $status): array
    {
        return match ($status) {
            PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded => ['status', __('payments.messages.paid')],
            PaymentStatus::Pending, PaymentStatus::Created => ['status', __('payments.messages.pending')],
            PaymentStatus::Failed => ['error', __('payments.messages.failed')],
            PaymentStatus::Expired => ['error', __('payments.errors.expired')],
        };
    }

    /**
     * @param  array{0: string, 1: string}  $flash
     */
    private function afterPayment(PaymentTransaction $payment, array $flash): RedirectResponse
    {
        $route = $payment->purpose === PaymentTransaction::PURPOSE_REGISTRATION_FEE ? 'member.application.show' : $payment->retryRoute();

        return redirect()->route($route)->with($flash[0], $flash[1]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
