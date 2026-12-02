<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §4.1 fields 7 (Address) and 8 (PIN Code).
 */
class MemberAddress extends Model
{
    public const TYPE_PRIMARY = 'primary';

    protected $fillable = ['address', 'pin_code'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * PIN code row in the Location Master (address reference only, C-02).
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
