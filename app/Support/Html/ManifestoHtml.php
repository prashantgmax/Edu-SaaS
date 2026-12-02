<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Manifesto text (SRS §9 field 3, rich text): strict allow-list of plain
 * formatting, no attributes at all — no links, images, styles or scripts
 * (T-06). Used when a manifesto is stored AND when it is shown, so a value
 * that reached the database some other way is still harmless.
 */
final class ManifestoHtml
{
    /** Kept, without any attribute. */
    public const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote'];

    /** The tag is removed, its text is kept (pasted from other programs). */
    private const UNWRAPPED = ['div', 'span', 'a', 'font', 'h1', 'h2', 'h5', 'h6', 'section', 'article', 'center', 'small', 'big', 'mark', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'pre', 'code', 'sub', 'sup', 's', 'strike', 'del', 'ins'];

    private const MAX_INPUT_BYTES = 500000;

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (strlen($html) > self::MAX_INPUT_BYTES) {
            return '';
        }

        return trim(self::sanitizer()->sanitize($html));
    }

    /**
     * What came from the form. Text typed without the editor (no tags at all)
     * keeps its line breaks. Anything that is not a string is nothing.
     */
    public static function fromInput(mixed $input): string
    {
        if (! is_string($input)) {
            return '';
        }
        if (preg_match('/<[a-z!\/?]/i', $input) !== 1) {
            $input = nl2br(e(trim(str_replace(["\r\n", "\r"], "\n", $input)), false));
        }

        return self::clean($input);
    }

    /**
     * The readable text without tags (for length checks and lists).
     */
    public static function text(?string $html): string
    {
        $spaced = (string) preg_replace('/<(br|\/p|\/li|\/h[34]|\/blockquote)\b[^>]*>/i', "\n$0", self::clean($html));

        return trim(html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \n\r\t\v\0\u{A0}");
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig)->withMaxInputLength(self::MAX_INPUT_BYTES);
            foreach (self::ALLOWED as $element) {
                $config = $config->allowElement($element, []);
            }
            foreach (self::UNWRAPPED as $element) {
                $config = $config->blockElement($element);
            }
            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
