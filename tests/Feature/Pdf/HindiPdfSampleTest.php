<?php

namespace Tests\Feature\Pdf;

use App\Support\Pdf\DomPdfRenderer;
use App\Support\Pdf\PdfAssets;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * C-08 Hindi PDF spike. The visual/shaping result is recorded in
 * docs/LOCALIZATION.md; these tests keep the PDF pipeline working.
 */
class HindiPdfSampleTest extends TestCase
{
    public function test_pdf_engine_is_bound_behind_the_interface(): void
    {
        $this->assertInstanceOf(DomPdfRenderer::class, app(PdfRenderer::class));
    }

    public function test_sample_command_writes_a_pdf_to_the_local_disk(): void
    {
        Storage::fake('local');

        $this->artisan('eams:pdf-sample')->assertSuccessful();

        $pdf = Storage::disk('local')->get('pdf-samples/hindi-dompdfrenderer.pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf);
    }

    public function test_dompdf_cannot_fetch_remote_resources(): void
    {
        $this->assertFalse((bool) config('dompdf.options.enable_remote'));
        $this->assertFalse((bool) config('dompdf.options.enable_php'));
        $this->assertFalse((bool) config('dompdf.options.enable_javascript'));
        $this->assertSame(['data://', 'file://'], array_keys((array) config('dompdf.options.allowed_protocols')));
    }

    public function test_file_urls_use_the_form_dompdf_resolves(): void
    {
        $this->assertSame('file://C:/app/resources/fonts/a.ttf', PdfAssets::fileUrl('C:\\app\\resources\\fonts\\a.ttf'));
        $this->assertSame('file:///var/www/resources/fonts/a.ttf', PdfAssets::fileUrl('/var/www/resources/fonts/a.ttf'));
    }
}
