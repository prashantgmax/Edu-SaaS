<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\PaymentTransaction;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Reconciliation (roadmap Phase 7): open orders are re-checked with the
 * gateway (captured → Paid, failed → Failed, expired without capture →
 * Expired); recently failed / expired orders are re-checked for late
 * captures. Scheduled in routes/console.php.
 */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'eams:payments:reconcile {--limit=500 : Maximum transactions per run}';

    protected $description = 'Re-check open and recently closed payments with the gateway (reconciliation, order expiry, late captures)';

    public function handle(PaymentService $payments): int
    {
        if (! $payments->isAvailable()) {
            $this->components->warn('Online payment is not configured; nothing to reconcile.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $lookback = now()->subDays(max(1, (int) config('payments.reconcile_lookback_days', 7)));

        $open = PaymentTransaction::query()
            ->whereIn('status', PaymentService::OPEN)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $recentlyClosed = PaymentTransaction::query()
            ->whereIn('status', [PaymentStatus::Expired, PaymentStatus::Failed])
            ->whereNotNull('gateway_order_id')
            ->whereNull('paid_at')
            ->where('created_at', '>=', $lookback)
            ->where(fn ($q) => $q->whereNull('reconciled_at')->orWhere('reconciled_at', '<=', now()->subHour()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $counts = ['updated' => 0, 'unchanged' => 0, 'unavailable' => 0];
        foreach ($open->concat($recentlyClosed) as $transaction) {
            $counts[$payments->reconcile($transaction)]++;
        }

        $this->components->info(sprintf('Checked %d payment(s): %d updated, %d unchanged, %d not reachable.',
            $open->count() + $recentlyClosed->count(), $counts['updated'], $counts['unchanged'], $counts['unavailable']));

        return self::SUCCESS;
    }
}
