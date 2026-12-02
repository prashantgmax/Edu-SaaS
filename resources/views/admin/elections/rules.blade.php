@php
    use App\Support\Elections\ElectionRules;

    $default = fn (string $key): ?string => match (true) {
        ElectionRules::CATALOG[$key]['default'] === null => null,
        ElectionRules::CATALOG[$key]['type'] === 'bool' => __(ElectionRules::CATALOG[$key]['default'] ? 'elections.rules.yes' : 'elections.rules.no'),
        ElectionRules::CATALOG[$key]['type'] === 'choice' => ElectionRules::optionLabel($key, ElectionRules::CATALOG[$key]['default']),
        default => (string) ElectionRules::CATALOG[$key]['default'],
    };
    $empty = fn (string $key): string => $default($key) === null ? __('elections.rules.undecided') : __('elections.rules.undecided_default', ['value' => $default($key)]);
@endphp

<x-layouts.admin :title="__('elections.rules.title')">
    <h1 class="h4 mb-1">{{ __('elections.rules.title') }}</h1>
    <p class="text-secondary small mb-1">{{ $election->localized('name') }} · <span class="font-monospace">{{ $election->code }}</span></p>
    <p class="text-secondary small">{{ __('elections.rules.intro') }}</p>

    <form method="POST" action="{{ route('admin.elections.rules.update', $election) }}" novalidate style="max-width: 56rem;">
        @csrf
        @method('PUT')

        @foreach (ElectionRules::CATALOG as $key => $definition)
            @php
                $value = $values[$key] ?? null;
                $off = $locked[$key];
            @endphp
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    @if ($definition['type'] === 'text')
                        <fieldset @disabled($off)>
                            <legend class="form-label fs-6">{{ __('elections.rules.'.$key) }}</legend>
                            <div class="form-text mt-0 mb-2">{{ __('elections.rules.'.$key.'_help') }}</div>
                            <div class="row g-3">
                                @foreach (['en' => 'english', 'hi' => 'hindi'] as $locale => $language)
                                    <div class="col-md-6">
                                        <label for="{{ $key }}_{{ $locale }}" class="form-label small">{{ __('elections.rules.'.$language) }}</label>
                                        <textarea id="{{ $key }}_{{ $locale }}" name="rules[{{ $key }}][{{ $locale }}]" rows="3" maxlength="5000" lang="{{ $locale }}" class="form-control">{{ old("rules.{$key}.{$locale}", $value[$locale] ?? '') }}</textarea>
                                        <x-field-error :name="'rules.'.$key.'.'.$locale" />
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @else
                        <label for="{{ $key }}" class="form-label">{{ __('elections.rules.'.$key) }}</label>
                        @if ($definition['type'] === 'bool')
                            <select id="{{ $key }}" name="rules[{{ $key }}]" class="form-select" style="max-width: 24rem;" @disabled($off)>
                                <option value="">{{ $empty($key) }}</option>
                                @foreach (['1' => 'yes', '0' => 'no'] as $option => $label)
                                    <option value="{{ $option }}" @selected((string) old("rules.{$key}", $value === null ? '' : ($value ? '1' : '0')) === (string) $option)>{{ __('elections.rules.'.$label) }}</option>
                                @endforeach
                            </select>
                        @elseif ($definition['type'] === 'choice')
                            <select id="{{ $key }}" name="rules[{{ $key }}]" class="form-select" style="max-width: 24rem;" @disabled($off)>
                                <option value="">{{ $empty($key) }}</option>
                                @foreach (ElectionRules::OPTIONS[$key] as $option)
                                    <option value="{{ $option }}" @selected(old("rules.{$key}", $value) === $option)>{{ ElectionRules::optionLabel($key, $option) }}</option>
                                @endforeach
                            </select>
                        @elseif ($definition['type'] === 'datetime')
                            <input id="{{ $key }}" name="rules[{{ $key }}]" type="datetime-local" step="60" class="form-control" style="max-width: 24rem;" @disabled($off)
                                   value="{{ old("rules.{$key}", $value === null ? '' : \App\Support\DateTimeDisplay::toDisplay(\Carbon\CarbonImmutable::parse($value))->format('Y-m-d\TH:i')) }}">
                            <div class="form-text">{{ $empty($key) }}: {{ __('elections.public.time_note') }}</div>
                        @else
                            <input id="{{ $key }}" name="rules[{{ $key }}]" type="number" min="0" max="1200" step="1" class="form-control" style="max-width: 24rem;" @disabled($off)
                                   value="{{ old("rules.{$key}", $value) }}" placeholder="{{ $empty($key) }}">
                        @endif
                        <x-field-error :name="'rules.'.$key" />
                    @endif

                    @if ($definition['per_post'])
                        @foreach ($election->positions as $contest)
                            <fieldset class="mt-3" @disabled($off)>
                                <legend class="form-label small fw-semibold">{{ __('elections.rules.for_post', ['post' => (string) $contest->position?->localized('name')]) }}</legend>
                                <div class="row g-3">
                                    @foreach (['en' => 'english', 'hi' => 'hindi'] as $locale => $language)
                                        <div class="col-md-6">
                                            <label for="post_{{ $contest->id }}_{{ $locale }}" class="form-label small">{{ __('elections.rules.'.$language) }}</label>
                                            <textarea id="post_{{ $contest->id }}_{{ $locale }}" name="posts[{{ $contest->id }}][{{ $locale }}]" rows="2" maxlength="5000" lang="{{ $locale }}" class="form-control">{{ old("posts.{$contest->id}.{$locale}", $postTexts[$contest->id][$locale] ?? '') }}</textarea>
                                            <x-field-error :name="'posts.'.$contest->id.'.'.$locale" />
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    @endif

                    @if ($off)
                        <div class="form-text">{{ __('elections.locked_part') }}</div>
                    @endif
                </div>
            </div>
        @endforeach

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
            <a href="{{ route('admin.elections.show', $election) }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
