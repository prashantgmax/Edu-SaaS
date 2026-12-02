<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Registration dropdown values (SRS §4.1). Values are business decisions;
 * seeded rows are flagged is_placeholder until an administrator saves them
 * on the Masters screen (BD-41).
 *
 * Inactive values are hidden from forms but stay on the records that
 * already use them; a value that is in use cannot be deleted.
 */
class MasterOption extends Model
{
    use HasBilingualAttributes, HasFactory, SoftDeletes;

    public const TYPE_GENDER = 'gender';

    public const TYPE_EDUCATION_QUALIFICATION = 'education_qualification';

    public const TYPE_PROFESSION = 'profession';

    public const TYPE_DESIGNATION = 'designation';

    public const TYPES = [
        self::TYPE_GENDER,
        self::TYPE_EDUCATION_QUALIFICATION,
        self::TYPE_PROFESSION,
        self::TYPE_DESIGNATION,
    ];

    /** members column that stores a value of each type. */
    public const MEMBER_COLUMNS = [
        self::TYPE_GENDER => 'gender_option_id',
        self::TYPE_EDUCATION_QUALIFICATION => 'education_qualification_option_id',
        self::TYPE_PROFESSION => 'profession_option_id',
        self::TYPE_DESIGNATION => 'designation_option_id',
    ];

    /** Lower-case letters, digits and underscores; fixed after creation. */
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,59}$/';

    protected $fillable = ['type', 'code', 'name_en', 'name_hi', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_placeholder' => 'boolean',
        ];
    }

    /**
     * Active values of one type, in display order (for forms).
     *
     * @param  Builder<self>  $query
     */
    public function scopeSelectable(Builder $query, string $type): void
    {
        $query->where('type', $type)->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Choices for a form field: the active values, plus the value already
     * stored on the record being edited even if it has since been
     * deactivated (so an old record never loses its value).
     *
     * @return Collection<int, self>
     */
    public static function optionsFor(string $type, ?int $currentId = null): Collection
    {
        return self::query()
            ->where('type', $type)
            ->where(fn (Builder $q) => $q->where('is_active', true)
                ->when($currentId !== null, fn (Builder $q) => $q->orWhere('id', $currentId)))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function memberColumn(): string
    {
        return self::MEMBER_COLUMNS[$this->type];
    }

    public function isInUse(): bool
    {
        return Member::query()->where($this->memberColumn(), $this->getKey())->exists();
    }
}
