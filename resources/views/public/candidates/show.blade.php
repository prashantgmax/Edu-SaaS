{{-- Only the fields in $fields (allow-list, BD-09) of published candidates. --}}
<x-layouts.public :title="__('candidates.public.title').' — '.$election->localized('name')">
    <h1 class="h3 mb-1">{{ __('candidates.public.title') }}</h1>
    <p class="mb-1">{{ $election->localized('name') }}</p>
    <p>
        <span class="badge text-bg-light border">{{ $election->status->label() }}</span>
        <a href="{{ route('elections.show', $election->code) }}" class="small">{{ __('candidates.public.election') }}</a>
    </p>

    @foreach ($contests as $row)
        <section class="card shadow-sm mb-3" aria-labelledby="post-{{ $row['contest']->id }}">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between gap-2">
                <h2 class="h5 mb-0" id="post-{{ $row['contest']->id }}">{{ $row['contest']->position?->localized('name') }}</h2>
                <span class="small text-secondary">{{ __('elections.positions.seats') }}: {{ $row['contest']->seats }}</span>
            </div>
            <ul class="list-group list-group-flush">
                @forelse ($row['candidates'] as $candidate)
                    @php($nomination = $candidate->nomination)
                    <li class="list-group-item">
                        <div class="d-flex gap-3">
                            @if (in_array('photo', $fields, true) && $nomination->snapshot_photo_file_upload_id)
                                <img src="{{ route('candidates.photo', [$election->code, $candidate->id]) }}" alt="{{ __('candidates.public.photo', ['name' => $nomination->snapshot_member_name]) }}" loading="lazy" class="border rounded flex-shrink-0" style="width: 4.5rem; height: 5.6rem; object-fit: cover;">
                            @endif
                            <div style="min-width: 0; overflow-wrap: anywhere;">
                                <div class="fw-semibold">{{ $nomination->snapshot_member_name }}</div>
                                @foreach (['membership_id' => 'snapshot_membership_id', 'designation' => 'snapshot_designation', 'institution' => 'snapshot_institution_name'] as $field => $column)
                                    @if (in_array($field, $fields, true) && filled($nomination->{$column}))
                                        <div class="small"><span class="text-secondary">{{ __('candidates.public.'.$field) }}:</span> {{ $nomination->{$column} }}</div>
                                    @endif
                                @endforeach
                                @if (in_array('introduction', $fields, true) && filled($nomination->candidate_introduction))
                                    <p class="small mt-2 mb-0" style="white-space: pre-line;">{{ $nomination->candidate_introduction }}</p>
                                @endif
                                @if (in_array('manifesto', $fields, true) && filled($nomination->manifesto))
                                    <details class="small mt-2">
                                        <summary>{{ __('candidates.public.manifesto') }}</summary>
                                        {{-- Sanitized when stored and again here (strict allow-list). --}}
                                        <div class="mt-2">{!! \App\Support\Html\ManifestoHtml::clean($nomination->manifesto) !!}</div>
                                    </details>
                                @endif
                            </div>
                        </div>
                    </li>
                @empty
                    <li class="list-group-item text-secondary">{{ __('candidates.public.none') }}</li>
                @endforelse
            </ul>
        </section>
    @endforeach
</x-layouts.public>
