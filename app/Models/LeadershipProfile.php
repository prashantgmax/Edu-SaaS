<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Public "Leadership" page entry (SRS §15).
 */
class LeadershipProfile extends Model
{
    use HasBilingualAttributes, SoftDeletes;

    protected $fillable = [
        'name_en', 'name_hi', 'designation_en', 'designation_hi', 'bio_en', 'bio_hi', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(FileUpload::class, 'photo_file_upload_id');
    }
}
