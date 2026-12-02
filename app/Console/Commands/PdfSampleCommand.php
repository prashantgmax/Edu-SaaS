<?php

namespace App\Console\Commands;

use App\Support\DateTimeDisplay;
use App\Support\Pdf\HindiPdfSample;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Writes the Hindi PDF sample (C-08) to storage/app/local/pdf-samples/
 * for visual review of the configured PDF engine.
 */
class PdfSampleCommand extends Command
{
    protected $signature = 'eams:pdf-sample';

    protected $description = 'Render the Hindi (Devanagari) PDF sample for visual review (C-08)';

    public function handle(PdfRenderer $renderer): int
    {
        $engine = class_basename($renderer);

        $pdf = $renderer->render('pdf.samples.hindi', [
            'engine' => $engine,
            'generatedAt' => DateTimeDisplay::format(now()),
            'lines' => HindiPdfSample::lines(),
            'paragraph' => HindiPdfSample::paragraph(),
        ]);

        $path = 'pdf-samples/hindi-'.strtolower($engine).'.pdf';
        Storage::disk('local')->put($path, $pdf);

        $this->components->info('Sample written to '.Storage::disk('local')->path($path));

        return self::SUCCESS;
    }
}
