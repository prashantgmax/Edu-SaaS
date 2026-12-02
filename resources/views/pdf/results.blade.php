{{--
    Result PDF (SRS §12). ENGLISH ONLY until C-08: it is refused when a text
    cannot be printed by the engine.
--}}
<x-layouts.pdf :title="__('election_results.public.title', [], 'en')">
    <h1>{{ $organization }}</h1>
    <h2>{{ __('election_results.public.title', [], 'en') }} — {{ $election->name_en }}</h2>
    <p class="muted">
        {{ $election->code }} · {{ __('election_results.published_on', [], 'en') }} {{ $published }}
        @if ($eligible > 0) · {{ __('election_results.eligible', ['count' => $eligible], 'en') }}@endif
    </p>

    @foreach ($contests as $row)
        <h3>{{ $row['contest']->position?->name_en }}</h3>
        <p class="muted">
            {{ __('election_results.seats', [], 'en') }}: {{ $row['contest']->seats }} · {{ __('election_results.votes_cast', [], 'en') }}: {{ $row['voted'] }}@if ($eligible > 0) · {{ __('election_results.turnout', [], 'en') }}: {{ \App\Support\Elections\ElectionResults::turnout($row['voted'], $eligible) }}@endif
        </p>
        <table>
            <thead>
                <tr><th>{{ __('election_results.rank', [], 'en') }}</th><th>{{ __('election_results.candidate', [], 'en') }}</th><th>{{ __('election_results.votes', [], 'en') }}</th><th>{{ __('election_results.outcome', [], 'en') }}</th></tr>
            </thead>
            <tbody>
                @foreach ($row['results'] as $result)
                    <tr>
                        <td>{{ $result->rank }}</td>
                        <td>{{ $result->candidate?->nomination?->snapshot_member_name }}</td>
                        <td>{{ $result->votes }}</td>
                        <td>{{ $result->is_winner ? __('election_results.elected', [], 'en') : '' }}{{ $result->is_winner && $result->tie_status === \App\Models\ElectionResult::TIE_RESOLVED ? ' ('.__('election_results.by_decision', [], 'en').')' : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</x-layouts.pdf>
