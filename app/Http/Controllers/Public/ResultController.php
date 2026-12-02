<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Election;
use App\Support\DateTimeDisplay;
use App\Support\Elections\ElectionResults;
use App\Support\Organization;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Public "Election Results" (SRS §12, §15): published results only, with
 * turnout, and the result PDF; the list is the election history.
 */
class ResultController extends Controller
{
    public function index(): View
    {
        return view('public.results.index', ['elections' => ElectionResults::published()->paginate(20)]);
    }

    public function show(string $code): View
    {
        $election = ElectionResults::published()->where('code', $code)->firstOrFail();

        return view('public.results.show', [
            'election' => $election,
            'contests' => ElectionResults::contests($election),
            'eligible' => ElectionResults::eligible($election),
            'pdf' => ElectionResults::pdfPossible($election),
        ]);
    }

    /**
     * Result PDF (SRS §12). English only until C-08 is decided.
     */
    public function pdf(string $code, PdfRenderer $pdf): Response|RedirectResponse
    {
        $election = ElectionResults::published()->where('code', $code)->firstOrFail();
        if (! ElectionResults::pdfPossible($election)) {
            return redirect()->route('results.show', $code)->with('error', __('election_results.pdf_unavailable'));
        }

        $bytes = $pdf->render('pdf.results', [
            'organization' => Organization::name(),
            'election' => $election,
            'contests' => ElectionResults::contests($election),
            'eligible' => ElectionResults::eligible($election),
            'published' => DateTimeDisplay::format(ElectionResults::publishedAt($election)),
        ]);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="result-'.$election->code.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
