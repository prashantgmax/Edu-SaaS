<?php

namespace Tests\Feature\Localization;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tests\TestCase;

/**
 * Laravel's page-number bar uses plain words as translation keys
 * ("Showing 1 to 20 of 45 results"). A translation file with one of those
 * names (lang/en/results.php) would turn the word into an array and break
 * every long list — found in Phase 19.
 */
class PaginationTextTest extends TestCase
{
    private const WORDS = ['Showing', 'to', 'of', 'results'];

    public function test_the_words_of_the_page_bar_are_texts_in_both_languages(): void
    {
        foreach (['en', 'hi'] as $locale) {
            foreach (self::WORDS as $word) {
                $this->assertIsString(__($word, [], $locale), "{$word} ({$locale})");
            }
        }
        foreach (self::WORDS as $word) {
            $this->assertNotSame($word, __($word, [], 'hi'), "{$word} is not translated into Hindi.");
        }
    }

    public function test_no_translation_file_is_named_like_a_plain_text_key(): void
    {
        $plain = array_map('strtolower', [...self::WORDS, ...array_keys((array) json_decode((string) file_get_contents(lang_path('hi.json')), true))]);
        $files = glob(lang_path('*/*.php'));
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertNotContains(strtolower(basename($file, '.php')), $plain, basename($file).' hides a plain text key.');
        }
    }

    public function test_the_page_bar_renders_in_both_languages(): void
    {
        Paginator::useBootstrapFive();
        $pages = fn (): string => (string) (new LengthAwarePaginator(range(1, 5), 50, 5, 2, ['path' => '/list']))->links()->render();

        app()->setLocale('en');
        $this->assertMatchesRegularExpression('/Showing\s+<span[^>]*>6<\/span>\s+to\s+<span[^>]*>10<\/span>\s+of\s+<span[^>]*>50<\/span>\s+results/', $pages());

        app()->setLocale('hi');
        $html = $pages();
        $this->assertStringContainsString('प्रविष्टियाँ', $html);
        foreach (['Showing', 'results', '>Previous', '>Next'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }
}
