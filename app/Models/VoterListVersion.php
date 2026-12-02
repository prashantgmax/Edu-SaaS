<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * VOTER SIDE. One version of an election's voter list (SRS §10). Versions are
 * never edited after freeze or deleted; amendments create a new version.
 * MySQL allows at most one frozen version per election.
 */
class VoterListVersion extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FROZEN = 'frozen';

    public const STATUS_SUPERSEDED = 'superseded';

    /** The steps of a version; everything else is final. */
    private const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_APPROVED, self::STATUS_SUPERSEDED],
        self::STATUS_APPROVED => [self::STATUS_PUBLISHED, self::STATUS_SUPERSEDED],
        self::STATUS_PUBLISHED => [self::STATUS_FROZEN, self::STATUS_SUPERSEDED],
        self::STATUS_FROZEN => [self::STATUS_SUPERSEDED],
    ];

    private const STEP_COLUMNS = ['status', 'approved_at', 'approved_by_user_id', 'published_at', 'published_by_user_id', 'frozen_at', 'frozen_by_user_id', 'updated_at'];

    /** Written once, when the list is complete. */
    private const SEAL_COLUMNS = ['eligible_count', 'excluded_count', 'content_hash', 'updated_at'];

    protected $hidden = ['frozen_election_key'];

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            $dirty = array_keys($version->getDirty());
            $sealing = $version->getOriginal('content_hash') === null && array_diff($dirty, self::SEAL_COLUMNS) === [];
            $from = (string) $version->getOriginal('status');
            // A replaced list keeps its history; only the status changes.
            $allowed = $version->status === self::STATUS_SUPERSEDED ? ['status', 'updated_at'] : self::STEP_COLUMNS;
            $stepping = array_diff($dirty, $allowed) === [] && in_array($version->status, self::TRANSITIONS[$from] ?? [], true);

            if (! $sealing && ! $stepping) {
                throw new LogicException('A voter list version cannot be changed.');
            }
        });

        static::deleting(fn (): never => throw new LogicException('Voter list versions are never deleted.'));
    }

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'rules_snapshot' => 'array',
            'eligible_count' => 'integer',
            'excluded_count' => 'integer',
            'generated_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'frozen_at' => 'datetime',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function parentVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_version_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(VoterEligibility::class);
    }
}
