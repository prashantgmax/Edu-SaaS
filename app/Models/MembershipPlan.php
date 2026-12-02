<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * SRS §7 membership plan. Names, fees and validity are configured by an
 * administrator (BD-03, C-12); nothing is hardcoded or seeded.
 *
 * A fee of 0.00 means no payment is due ("if fee applies", SRS §4.2).
 * Plan details are SNAPSHOTTED onto each membership period and each payment,
 * so editing a plan never changes past records.
 */
class MembershipPlan extends Model
{
    use HasBilingualAttributes, HasFactory, SoftDeletes;

    public const PURPOSE_REGISTRATION = 'registration_fee';

    public const PURPOSE_RENEWAL = 'renewal_fee';

    /** Lower-case letters, digits, "-" and "_"; fixed after creation (it is snapshotted). */
    public const CODE_PATTERN = '/^[a-z0-9][a-z0-9_-]{1,39}$/';

    protected $fillable = [
        'code', 'name_en', 'name_hi', 'description_en', 'description_hi',
        'registration_fee', 'renewal_fee', 'currency', 'validity_months', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'registration_fee' => 'decimal:2',
            'renewal_fee' => 'decimal:2',
            'validity_months' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class);
    }

    /**
     * Active plans in display order (for the registration form).
     *
     * @param  Builder<self>  $query
     */
    public function scopeSelectable(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The fee for a payment purpose, as a DECIMAL string. Payments always
     * take their amount from here on the server — never from the client.
     */
    public function feeFor(string $purpose): string
    {
        return match ($purpose) {
            self::PURPOSE_REGISTRATION => Money::normalize((string) $this->registration_fee),
            self::PURPOSE_RENEWAL => Money::normalize((string) $this->renewal_fee),
            default => throw new InvalidArgumentException("Unknown fee purpose [{$purpose}]."),
        };
    }

    public function requiresPayment(string $purpose): bool
    {
        return ! Money::isZero($this->feeFor($purpose));
    }

    /**
     * Columns copied onto a member_memberships row when a membership period
     * starts, so later plan edits never alter it.
     *
     * @return array{membership_plan_id: int, plan_code: string, plan_name_en: string, plan_name_hi: string,
     *     registration_fee: string, renewal_fee: string, currency: string, validity_months: ?int}
     */
    public function snapshot(): array
    {
        return [
            'membership_plan_id' => (int) $this->getKey(),
            'plan_code' => (string) $this->code,
            'plan_name_en' => (string) $this->name_en,
            'plan_name_hi' => (string) $this->name_hi,
            'registration_fee' => $this->feeFor(self::PURPOSE_REGISTRATION),
            'renewal_fee' => $this->feeFor(self::PURPOSE_RENEWAL),
            'currency' => (string) $this->currency,
            'validity_months' => $this->validity_months,
        ];
    }

    public function isInUse(): bool
    {
        return Member::query()->where('membership_plan_id', $this->getKey())->exists()
            || MemberMembership::query()->where('membership_plan_id', $this->getKey())->exists();
    }
}
