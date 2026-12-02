<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Gateway-level payment ledger (SRS §7). Fully guarded: written only by the
 * payment service after server-side amount calculation and signature /
 * webhook verification (Phase 7). Never deleted.
 */
class PaymentTransaction extends Model
{
    public const PURPOSE_REGISTRATION_FEE = 'registration_fee';

    public const PURPOSE_RENEWAL_FEE = 'renewal_fee';

    public const PURPOSE_NOMINATION_FEE = 'nomination_fee';

    protected $hidden = ['active_payable_key', 'metadata'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'attempts' => 'integer',
            'signature_verified_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'expires_at' => 'datetime',
            'reconciled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Where the member continues when a payment is not completed.
     */
    public function retryRoute(): string
    {
        return match ($this->purpose) {
            self::PURPOSE_REGISTRATION_FEE => 'member.application.review',
            self::PURPOSE_RENEWAL_FEE => 'member.renewal.show',
            self::PURPOSE_NOMINATION_FEE => 'member.nominations.index',
            default => 'member.payments.index',
        };
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function membershipPayment(): HasOne
    {
        return $this->hasOne(MembershipPayment::class);
    }

    public function nominationPayment(): HasOne
    {
        return $this->hasOne(NominationPayment::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(PaymentWebhook::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(PaymentReceipt::class);
    }
}
