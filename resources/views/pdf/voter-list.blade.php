{{--
    Voter list PDF (roadmap Phase 16). ENGLISH ONLY until C-08: the export is
    refused when a row holds text the engine cannot print.
--}}
<x-layouts.pdf :title="__('voters.title', [], 'en')">
    <h1>{{ $organization }}</h1>
    <h2>{{ __('voters.title', [], 'en') }} — {{ $election }}</h2>
    <p class="muted">
        {{ __('voters.version', [], 'en') }} {{ $version->version_number }} · {{ $status }}@if ($frozenAt) · {{ $frozenAt }}@endif · {{ $scope }}: {{ count($rows) }}<br>
        {{ __('voters.content_hash', [], 'en') }}: {{ $version->content_hash }}
    </p>
    <table style="font-size: 9pt;">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</x-layouts.pdf>
