<?php

namespace App\Support;

/**
 * Organization identity for layouts, PDFs and messages.
 *
 * Placeholder values until SRS §27 S-01 is confirmed; Phase 21 reads them
 * from website_settings instead of config.
 */
final class Organization
{
    public static function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        $name = $locale === 'hi'
            ? config('eams.organization.name_hi')
            : config('eams.organization.name_en');

        return (string) ($name ?: config('eams.organization.name_en'));
    }

    public static function shortName(): string
    {
        return (string) config('eams.organization.short_name', 'EAMS');
    }

    /**
     * Public URL of the logo, or null while none is configured (S-01).
     */
    public static function logoUrl(): ?string
    {
        $path = self::logoPath();

        return $path === null ? null : asset(str_replace('\\', '/', ltrim(substr($path, strlen((string) realpath(public_path()))), '/\\')));
    }

    /**
     * The logo for PDFs (no file or network access by the PDF engine).
     */
    public static function logoDataUri(): ?string
    {
        $path = self::logoPath();

        return $path === null ? null : 'data:'.mime_content_type($path).';base64,'.base64_encode((string) file_get_contents($path));
    }

    /**
     * A PNG / JPEG inside public/ only — never a path outside it.
     */
    private static function logoPath(): ?string
    {
        $configured = (string) config('eams.organization.logo', '');
        if ($configured === '') {
            return null;
        }

        $root = realpath(public_path());
        $path = realpath(public_path($configured));

        return $path !== false && $root !== false && is_file($path)
            && str_starts_with($path, $root.DIRECTORY_SEPARATOR)
            && in_array(mime_content_type($path), ['image/png', 'image/jpeg'], true) ? $path : null;
    }
}
