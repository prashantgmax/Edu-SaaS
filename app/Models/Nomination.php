<?php

namespace App\Models;

use App\Enums\NominationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * SRS §9 nomination. Only the two free-text form fields (manifesto,
 * candidate introduction) are mass assignable; election, post, member,
 * status, fee and the §9.1 snapshot are set by the nomination service.
 */
class Nomination extends Model
{
    use HasFactory;

    protected $fillable = ['manifesto', 'candidate_introduction'];

    protected function casts(): array
    {
        return [
            'status' => NominationStatus::class,
            'fee_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(NominationDocument::class)->orderBy('sort_order');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(NominationStatusHistory::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(NominationPayment::class);
    }

    public function candidate(): HasOne
    {
        return $this->hasOne(Candidate::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    public function snapshotPhoto(): BelongsTo
    {
        return $this->belongsTo(FileUpload::class, 'snapshot_photo_file_upload_id');
    }
}
