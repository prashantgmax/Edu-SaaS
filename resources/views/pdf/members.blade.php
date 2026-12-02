{{--
    Member list PDF (roadmap Phase 10). ENGLISH ONLY until C-08: the export is
    refused when a row holds text the engine cannot print.
--}}
<x-layouts.pdf :title="__('members.title', [], 'en')">
    <h1>{{ $organization }}</h1>
    <h2>{{ __('members.title', [], 'en') }}</h2>
    <table style="font-size: 8pt;">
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
