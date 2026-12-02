<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\TestCase;

/**
 * R-19-09: Hindi and English must be complete. Fails when a translation key
 * exists in one language but not the other, when a value is empty, or when
 * :placeholders differ between languages.
 */
class TranslationKeysTest extends TestCase
{
    private const LANGUAGES = ['en', 'hi'];

    private static function langPath(string $locale): string
    {
        return dirname(__DIR__, 3).'/lang/'.$locale;
    }

    /**
     * @return array<string, string> "file.key.sub" => value
     */
    private static function flatten(array $array, string $prefix): array
    {
        $flat = [];
        foreach ($array as $key => $value) {
            $path = $prefix.'.'.$key;
            if (is_array($value)) {
                $flat += self::flatten($value, $path);
            } else {
                $flat[$path] = (string) $value;
            }
        }

        return $flat;
    }

    /**
     * @return array<string, string>
     */
    private static function load(string $locale): array
    {
        $all = [];
        foreach (glob(self::langPath($locale).'/*.php') as $file) {
            $all += self::flatten(require $file, basename($file, '.php'));
        }

        return $all;
    }

    public function test_both_languages_have_the_same_files(): void
    {
        $files = [];
        foreach (self::LANGUAGES as $locale) {
            $names = array_map('basename', glob(self::langPath($locale).'/*.php'));
            sort($names);
            $files[$locale] = $names;
        }

        $this->assertNotEmpty($files['en']);
        $this->assertSame($files['en'], $files['hi']);
    }

    public function test_every_key_exists_in_both_languages(): void
    {
        $en = self::load('en');
        $hi = self::load('hi');

        $this->assertSame([], array_keys(array_diff_key($en, $hi)), 'Keys missing in Hindi');
        $this->assertSame([], array_keys(array_diff_key($hi, $en)), 'Keys missing in English');
    }

    public function test_no_value_is_empty(): void
    {
        foreach (self::LANGUAGES as $locale) {
            foreach (self::load($locale) as $key => $value) {
                $this->assertNotSame('', trim($value), "Empty translation [{$locale}] {$key}");
            }
        }
    }

    public function test_placeholders_match_between_languages(): void
    {
        $en = self::load('en');
        $hi = self::load('hi');

        foreach ($en as $key => $value) {
            if (! isset($hi[$key])) {
                continue;
            }

            preg_match_all('/:[a-z_]+/', $value, $enPlaceholders);
            preg_match_all('/:[a-z_]+/', $hi[$key], $hiPlaceholders);

            $a = array_unique($enPlaceholders[0]);
            $b = array_unique($hiPlaceholders[0]);
            sort($a);
            sort($b);

            $this->assertSame($a, $b, "Placeholder mismatch for {$key}");
        }
    }
}
