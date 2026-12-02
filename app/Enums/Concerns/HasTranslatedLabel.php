<?php

namespace App\Enums\Concerns;

/**
 * Translated labels for string-backed enums.
 *
 * The enum must define translationGroup(), e.g. "membership_status";
 * labels live in lang/{locale}/enums.php under that group.
 */
trait HasTranslatedLabel
{
    abstract public static function translationGroup(): string;

    public function label(): string
    {
        return __('enums.'.static::translationGroup().'.'.$this->value);
    }

    /**
     * @return array<string, string> value => translated label, in declaration order
     */
    public static function options(): array
    {
        $options = [];

        foreach (static::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, static::cases());
    }
}
