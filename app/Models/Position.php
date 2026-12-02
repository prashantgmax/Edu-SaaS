<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Position master (C-25). Seeded with the three SRS §8.3 positions.
 */
class Position extends Model
{
    use HasBilingualAttributes, HasFactory, SoftDeletes;

    public const NATIONAL_PRESIDENT = 'national_president';

    public const VICE_PRESIDENT = 'vice_president';

    public const GENERAL_SECRETARY = 'general_secretary';

    protected $fillable = ['election_level_id', 'code', 'name_en', 'name_hi', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function electionLevel(): BelongsTo
    {
        return $this->belongsTo(ElectionLevel::class);
    }

    public function electionPositions(): HasMany
    {
        return $this->hasMany(ElectionPosition::class);
    }
}
