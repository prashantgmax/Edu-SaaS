{{-- Schedule of one election: needs $election. --}}
<dl class="row small mb-0">
    @foreach (array_keys(\App\Support\Elections\ElectionSchedule::FIELDS) as $field)
        <dt class="col-sm-5">{{ __('elections.fields.'.$field) }}</dt>
        <dd class="col-sm-7">{{ $election->{$field} ? \App\Support\DateTimeDisplay::format($election->{$field}) : '—' }}</dd>
    @endforeach
</dl>
