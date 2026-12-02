<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Razorpay webhook (POST /api/webhooks/razorpay). Stateless, no session, no
 * CSRF; authenticated only by the HMAC signature over the raw body.
 * Idempotent by the X-Razorpay-Event-Id header.
 */
class RazorpayWebhookController extends Controller
{
    private const MAX_BYTES = 262144;

    public function __invoke(Request $request, PaymentService $payments): JsonResponse
    {
        $raw = (string) $request->getContent();

        if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
            return response()->json(['ok' => false], 400);
        }

        $status = $payments->handleWebhook(
            $raw,
            $request->header('X-Razorpay-Signature'),
            $request->header('X-Razorpay-Event-Id'),
        );

        return response()->json(['ok' => $status === 200], $status);
    }
}
