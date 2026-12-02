<?php

namespace App\Support\Pdf;

/**
 * Renders a Blade view to PDF bytes.
 *
 * Callers (receipts, ID cards, result PDFs, reports) depend on this
 * interface only, so the engine can change after the Hindi rendering
 * decision (C-08) without touching them.
 */
interface PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     * @return string raw PDF bytes
     */
    public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait'): string;
}
