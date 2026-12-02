<?php

namespace App\Models\Concerns;

/**
 * Bilingual columns stored as {attribute}_en / {attribute}_hi (T-02).
 *
 *   $plan->localized('name')        // name_hi when the UI is Hindi, else name_en
 *   $plan->localized('name', 'en')  // explicit locale
 *
 * Falls back to English when the Hindi value is empty.
 */
trait HasBilingualAttributes
{
    public function localized(string $attribute, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $value = $locale === 'hi' ? $this->getAttribute($attribute.'_hi') : null;

        if ($value === null || $value === '') {
            $value = $this->getAttribute($attribute.'_en');
        }

        return $value === null ? null : (string) $value;
    }
}
