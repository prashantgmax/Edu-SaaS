<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only WhatsApp opt-in / opt-out history (SRS §13, C-15).
 * The latest row per user and channel is the current consent.
 */
class CommunicationConsent extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    public const OPTED_IN = 'opted_in';

    public const OPTED_OUT = 'opted_out';

    protected $hidden = ['ip_address', 'user_agent'];

    protected function casts(): array
    {
        return [
            'consented_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
