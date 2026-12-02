{{-- Published result post by post, with turnout. Used by the public page and the member area. --}}
@foreach ($contests as $row)
    <section class="card shadow-sm mb-3" aria-labelledby="result-{{ $row['contest']->id }}">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between gap-2">
            <h2 class="h5 mb-0" id="result-{{ $row['contest']->id }}">{{ $row['contest']->position?->localized('name') }}</h2>
            <span class="small text-secondary">
                {{ __('election_results.seats') }}: {{ $row['contest']->seats }} ·
                {{ __('election_results.votes_cast') }}: {{ $row['voted'] }}@if ($eligible > 0) · {{ __('election_results.turnout') }}: {{ \App\Support\Elections\ElectionResults::turnout($row['voted'], $eligible) }}@endif
            </span>
        </div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr><th scope="col">{{ __('election_results.rank') }}</th><th scope="col">{{ __('election_results.candidate') }}</th><th scope="col" class="text-end">{{ __('election_results.votes') }}</th><th scope="col"><span class="visually-hidden">{{ __('election_results.outcome') }}</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($row['results'] as $result)
                        <tr @class(['table-success' => $result->is_winner])>
                            <td>{{ $result->rank }}</td>
                            <td style="overflow-wrap: anywhere;">{{ $result->candidate?->nomination?->snapshot_member_name }}</td>
                            <td class="text-end">{{ $result->votes }}</td>
                            <td>
                                @if ($result->is_winner)
                                    <span class="badge text-bg-success">{{ __('election_results.elected') }}</span>
                                @endif
                                @if ($result->is_winner && $result->tie_status === \App\Models\ElectionResult::TIE_RESOLVED)
                                    <span class="small text-secondary d-block">{{ __('election_results.by_decision') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endforeach
