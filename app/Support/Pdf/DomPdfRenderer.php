<?php

namespace App\Support\Pdf;

use Barryvdh\DomPDF\PDF;
use Illuminate\Contracts\Foundation\Application;

/**
 * DomPDF engine (SRS §21). See C-08 for its Devanagari limitation.
 */
final class DomPdfRenderer implements PdfRenderer
{
    public function __construct(private readonly Application $app) {}

    public function render(string $view, array $data = [], string $paper = 'a4', string $orientation = 'portrait'): string
    {
        /** @var PDF $pdf */
        $pdf = $this->app->make('dompdf.wrapper');

        return $pdf->loadView($view, $data)
            ->setPaper($paper, $orientation)
            ->output();
    }
}
