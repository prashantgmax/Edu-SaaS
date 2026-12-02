<?php

namespace App\Support\Pdf;

/**
 * Which text the current PDF engine can print. DomPDF cannot shape Devanagari
 * (C-08, undecided), so Hindi text must never reach a PDF.
 */
final class PdfText
{
    /**
     * Latin script plus common punctuation and digits.
     */
    public static function printable(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match('/^[\p{Latin}\p{Common}\p{Inherited}]+$/u', $text) === 1;
    }
}
