<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Website / organization setting (SRS §15). Bilingual values are stored as
 * {"en": "...", "hi": "..."}.
 */
class WebsiteSetting extends Model
{
    protected $fillable = ['key', 'group', 'value', 'is_public'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'is_public' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
