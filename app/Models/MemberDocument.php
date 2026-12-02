<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §4.1 fields 14 (Profile Photo) and 15 (Identity Proof). Files are on the
 * private disk; access is authorized per request (owner + verification roles).
 */
class MemberDocument extends Model
{
    public const TYPE_PROFILE_PHOTO = 'profile_photo';

    public const TYPE_IDENTITY_PROOF = 'identity_proof';

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'is_current' => 'boolean',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function fileUpload(): BelongsTo
    {
        return $this->belongsTo(FileUpload::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
