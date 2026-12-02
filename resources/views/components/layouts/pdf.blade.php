{{--
    PDF layout (receipts, ID cards, results, reports), rendered through
    App\Support\Pdf\PdfRenderer. No remote fetches; local files only.

    HINDI: blocked on decision C-08. The Phase 1 spike showed DomPDF cannot
    shape Devanagari (no conjuncts, no matra reordering) and cannot read WOFF
    fonts. Until the engine decision, PDFs use DomPDF's bundled DejaVu Sans,
    which has no Devanagari glyphs — do not render Hindi text in PDFs yet.
    See docs/LOCALIZATION.md §PDF.
--}}
@props(['title' => ''])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 18mm 15mm; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10.5pt;
            color: #212529;
        }

        h1 { font-size: 15pt; margin: 0 0 8pt; }
        h2 { font-size: 12pt; margin: 12pt 0 6pt; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.5pt solid #adb5bd; padding: 4pt 6pt; text-align: left; vertical-align: top; }
        .muted { color: #6c757d; font-size: 8.5pt; }
    </style>
</head>
<body>
    {{ $slot }}
</body>
</html>
