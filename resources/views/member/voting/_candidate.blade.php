{{-- One candidate: number on the ballot, name, short fields of the public list (BD-09). --}}
<span class="d-flex gap-3 align-items-center" style="min-width: 0;">
    @if (in_array('photo', $fields, true) && $candidate->nomination?->snapshot_photo_file_upload_id)
        <img src="{{ route('candidates.photo', [$election->code, $candidate->id]) }}" alt="" class="border rounded flex-shrink-0" style="width: 3.2rem; height: 4rem; object-fit: cover;">
    @endif
    <span style="min-width: 0; overflow-wrap: anywhere;">
        <span class="fw-semibold">{{ $candidate->ballotOption->display_order }}. {{ $candidate->nomination?->snapshot_member_name }}</span>
        @foreach (['membership_id' => 'snapshot_membership_id', 'designation' => 'snapshot_designation', 'institution' => 'snapshot_institution_name'] as $field => $column)
            @if (in_array($field, $fields, true) && filled($candidate->nomination?->{$column}))
                <span class="d-block small text-secondary">{{ __('candidates.public.'.$field) }}: {{ $candidate->nomination->{$column} }}</span>
            @endif
        @endforeach
    </span>
</span>
