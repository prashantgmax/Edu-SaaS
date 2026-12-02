{{--
    C-08 Hindi PDF rendering sample. Each line exercises a shaping feature
    a correct Devanagari renderer must handle. Used by `php artisan
    eams:pdf-sample` and tests/Feature/Pdf/HindiPdfSampleTest.
--}}
<x-layouts.pdf title="Hindi PDF sample">
    <h1>Hindi PDF rendering sample (C-08)</h1>
    <p class="muted">Engine: {{ $engine }} · {{ $generatedAt }}</p>

    <table>
        <thead>
            <tr><th style="width: 34%;">Feature</th><th>Hindi text</th></tr>
        </thead>
        <tbody>
            @foreach ($lines as $feature => $text)
                <tr>
                    <td>{{ $feature }}</td>
                    <td class="hi" lang="hi">{{ $text }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Mixed paragraph</h2>
    <p class="hi" lang="hi">{{ $paragraph }}</p>
</x-layouts.pdf>
