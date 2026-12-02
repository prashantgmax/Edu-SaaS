{{-- Election, exactly the SRS §8.1 fields. Locked parts are shown but not editable. --}}
@php
    $editing = $election !== null;
    $locked ??= ['details' => false, 'schedule' => false];
    $local = fn (string $field) => $election?->{$field} ? \App\Support\DateTimeDisplay::toDisplay($election->{$field})->format('Y-m-d\TH:i') : null;
@endphp

<x-layouts.admin :title="__($editing ? 'elections.edit_title' : 'elections.create_title')">
    <h1 class="h4 mb-3">{{ __($editing ? 'elections.edit_title' : 'elections.create_title') }}</h1>

    <form method="POST" action="{{ $editing ? route('admin.elections.update', $election) : route('admin.elections.store') }}" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                @if ($locked['details'])
                    <div class="alert alert-info small">{{ __('elections.locked_part') }}</div>
                @endif
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="code" class="form-label">{{ __('admin.elections.code') }}</label>
                        @if ($editing)
                            <input id="code" type="text" class="form-control font-monospace" value="{{ $election->code }}" disabled aria-describedby="code-help">
                            <div id="code-help" class="form-text">{{ __('elections.code_fixed') }}</div>
                        @else
                            <input id="code" name="code" type="text" maxlength="40" required value="{{ old('code') }}" aria-describedby="code-help" @class(['form-control font-monospace', 'is-invalid' => $errors->has('code')])>
                            <div id="code-help" class="form-text">{{ __('elections.code_help') }}</div>
                            <x-field-error name="code" />
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label for="election_level_id" class="form-label">{{ __('elections.fields.election_level_id') }}</label>
                        <select id="election_level_id" name="election_level_id" @disabled($locked['details']) @class(['form-select', 'is-invalid' => $errors->has('election_level_id')])>
                            @foreach ($levels as $level)
                                <option value="{{ $level->id }}" @selected((string) old('election_level_id', $election?->election_level_id) === (string) $level->id)>{{ $level->localized('name') }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('admin.elections.scope') }}: {{ __('common.national_level') }}</div>
                        <x-field-error name="election_level_id" />
                    </div>
                    @foreach (['en', 'hi'] as $locale)
                        <div class="col-md-6">
                            <label for="name_{{ $locale }}" class="form-label">{{ __('elections.fields.name_'.$locale) }}</label>
                            <input id="name_{{ $locale }}" name="name_{{ $locale }}" type="text" maxlength="200" required lang="{{ $locale }}" @disabled($locked['details'])
                                   value="{{ old('name_'.$locale, $election?->{'name_'.$locale}) }}" @class(['form-control', 'is-invalid' => $errors->has('name_'.$locale)])>
                            <x-field-error :name="'name_'.$locale" />
                        </div>
                    @endforeach
                    @foreach (['description' => 4, 'rules' => 8] as $text => $rows)
                        @foreach (['en', 'hi'] as $locale)
                            @php($field = $text.'_'.$locale)
                            <div class="col-md-6">
                                <label for="{{ $field }}" class="form-label">{{ __('elections.fields.'.$field) }}</label>
                                <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" maxlength="{{ $text === 'rules' ? 30000 : 5000 }}" lang="{{ $locale }}" @disabled($locked['details'])
                                          @class(['form-control', 'is-invalid' => $errors->has($field)])>{{ old($field, $election?->{$field}) }}</textarea>
                                <x-field-error :name="$field" />
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ __('elections.schedule') }}</div>
            <div class="card-body">
                @if ($locked['schedule'])
                    <div class="alert alert-info small">{{ __('elections.locked_part') }}</div>
                @endif
                <p class="form-text mt-0">{{ __('elections.times_help') }}</p>
                <div class="row g-3">
                    @foreach (array_keys(\App\Support\Elections\ElectionSchedule::FIELDS) as $field)
                        <div class="col-sm-6 col-xl-3">
                            <label for="{{ $field }}" class="form-label">{{ __('elections.fields.'.$field) }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="datetime-local" step="60" @disabled($locked['schedule'])
                                   value="{{ old($field, $local($field)) }}" @class(['form-control', 'is-invalid' => $errors->has($field)])>
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <p class="form-text">{{ __('elections.draft_help') }}</p>
        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
            <a href="{{ $editing ? route('admin.elections.show', $election) : route('admin.elections.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
