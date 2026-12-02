<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * SRS §8.2 election level. Only "national" exists (C-03).
 */
class ElectionLevel extends Model
{
    use HasBilingualAttributes, SoftDeletes;

    public const NATIONAL = 'national';

    protected $fillable = ['code', 'name_en', 'name_hi', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    public function elections(): HasMany
    {
        return $this->hasMany(Election::class);
    }
}
