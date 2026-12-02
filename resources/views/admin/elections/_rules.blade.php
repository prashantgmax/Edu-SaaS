{{-- Rule overview: needs $rules (ElectionRule rows of the election) and $election with positions. --}}
@php
    use App\Support\Elections\ElectionRules;

    $show = function (string $key, mixed $value): string {
        return match (ElectionRules::CATALOG[$key]['type']) {
            'bool' => __($value ? 'elections.rules.yes' : 'elections.rules.no'),
            'choice' => ElectionRules::optionLabel($key, (string) $value),
            'datetime' => \App\Support\DateTimeDisplay::format(\Carbon\CarbonImmutable::parse($value)),
            'text' => (string) (($value[app()->getLocale()] ?? null) ?: ($value['en'] ?? null) ?: ($value['hi'] ?? '')),
            default => (string) $value,
        };
    };
@endphp

<dl class="row small mb-0">
    @foreach (ElectionRules::CATALOG as $key => $definition)
        @php($rule = $rules->first(fn ($row) => $row->rule_key === $key && $row->election_position_id === null))
        <dt class="col-sm-5">{{ __('elections.rules.'.$key) }}</dt>
        <dd class="col-sm-7" style="white-space: pre-line;">{{ $rule !== null ? $show($key, $rule->value) : ($definition['default'] === null ? __('elections.rules.undecided') : __('elections.rules.undecided_default', ['value' => $show($key, $definition['default'])])) }}</dd>
    @endforeach
    @foreach ($rules->whereNotNull('election_position_id') as $rule)
        <dt class="col-sm-5">{{ __('elections.rules.for_post', ['post' => (string) $election->positions->firstWhere('id', $rule->election_position_id)?->position?->localized('name')]) }}</dt>
        <dd class="col-sm-7" style="white-space: pre-line;">{{ $show($rule->rule_key, $rule->value) }}</dd>
    @endforeach
</dl>
