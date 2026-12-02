<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-managed notification template per event × channel × locale (SRS §13).
 */
class NotificationTemplate extends Model
{
    protected $fillable = [
        'event_key', 'channel', 'locale', 'subject', 'body',
        'whatsapp_template_name', 'whatsapp_language', 'variables', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
