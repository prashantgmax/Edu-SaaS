<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * CMS page (About Us, Membership Information, Privacy Policy, ...). SRS §15.
 */
class WebsitePage extends Model
{
    use HasBilingualAttributes, SoftDeletes;

    protected $fillable = [
        'slug', 'title_en', 'title_hi', 'content_en', 'content_hi',
        'meta_description_en', 'meta_description_hi', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }
}
