<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * SRS §17 categories: Registration, Membership, Payment, Nomination, Voting, Other.
 */
class SupportTicketCategory extends Model
{
    use HasBilingualAttributes, SoftDeletes;

    protected $fillable = ['code', 'name_en', 'name_hi', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }
}
