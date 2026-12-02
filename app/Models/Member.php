<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A membership application / member profile (SRS §4–§5).
 *
 * Only the SRS §4.1 profile fields are mass assignable. status,
 * registration_reference, membership_id and the workflow timestamps are set
 * exclusively by the registration / verification services.
 */
class Member extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'father_or_husband_name',
        'date_of_birth',
        'gender_option_id',
        'education_qualification_option_id',
        'profession_option_id',
        'institution_name',
        'designation_option_id',
        'designation_other',
        'experience_years',
        'membership_plan_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'experience_years' => 'integer',
            'status' => MembershipStatus::class,
            'status_changed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'gender_option_id');
    }

    public function educationQualification(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'education_qualification_option_id');
    }

    public function profession(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'profession_option_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(MasterOption::class, 'designation_option_id');
    }

    public function membershipPlan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class);
    }

    public function address(): HasOne
    {
        return $this->hasOne(MemberAddress::class)->where('type', MemberAddress::TYPE_PRIMARY);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(MemberMembership::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(MembershipStatusHistory::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(MembershipCard::class);
    }

    public function membershipPayments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class);
    }

    public function nominations(): HasMany
    {
        return $this->hasMany(Nomination::class);
    }

    public function candidacies(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    /**
     * Registration-fee payments for this application (Phase 7 writes them).
     */
    public function registrationPayments(): MorphMany
    {
        return $this->morphMany(PaymentTransaction::class, 'payable')
            ->where('purpose', PaymentTransaction::PURPOSE_REGISTRATION_FEE);
    }

    /**
     * Only a Draft can be edited by the applicant (SRS §4.3).
     */
    public function isDraft(): bool
    {
        return $this->status === MembershipStatus::Draft;
    }

    public function currentDocument(string $type): ?MemberDocument
    {
        return $this->documents()
            ->where('document_type', $type)
            ->where('is_current', true)
            ->latest('id')
            ->first();
    }
}
