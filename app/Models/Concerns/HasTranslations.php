<?php

namespace App\Models\Concerns;

/**
 * Champs traduits stockés en JSON : {"fr": "...", "ar": "...", "en": "..."}.
 */
trait HasTranslations
{
    public function tr(string $attribute, ?string $locale = null, ?string $fallback = null): string
    {
        $values = $this->{$attribute} ?? [];
        $locale ??= app()->getLocale();

        foreach (array_filter([$locale, $fallback, 'fr', 'ar', 'en']) as $l) {
            if (! empty($values[$l])) {
                return $values[$l];
            }
        }

        return '';
    }
}
