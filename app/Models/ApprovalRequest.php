<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Maker-checker request (SRS §14, Phase 12). MySQL enforces maker ≠ checker
 * with a CHECK constraint; ApprovalService also enforces permission, scope,
 * staleness and expiry.
 *
 * What was requested can never be changed afterwards, a closed request can
 * never be reopened, and requests are never deleted.
 */
class ApprovalRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_EXECUTED = 'executed';

    public const STATUS_STALE = 'stale';

    /** Allowed status changes; everything else is final. */
    private const TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_EXPIRED, self::STATUS_STALE],
        self::STATUS_APPROVED => [self::STATUS_EXECUTED],
    ];

    private const CHANGEABLE = ['status', 'decided_by_user_id', 'decided_at', 'decision_comment', 'executed_at', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (self $request): void {
            $from = (string) $request->getOriginal('status');

            if (array_diff(array_keys($request->getDirty()), self::CHANGEABLE) !== []
                || ! in_array($request->status, self::TRANSITIONS[$from] ?? [], true)
                || ($request->getOriginal('decided_by_user_id') !== null && $request->isDirty(['decided_by_user_id', 'decided_at', 'decision_comment']))) {
                throw new LogicException('An approval request cannot be changed after it was made.');
            }
        });

        static::deleting(fn (): never => throw new LogicException('Approval requests are never deleted.'));
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_EXECUTED, self::STATUS_REJECTED, self::STATUS_EXPIRED, self::STATUS_STALE];
    }

    public function isOverdue(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
