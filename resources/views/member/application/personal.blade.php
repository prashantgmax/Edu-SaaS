@php($address = $member->address)

<x-layouts.member :title="__('membership.application.steps.personal')">
    <h1 class="h4 mb-3">{{ __('membership.application.title') }}</h1>
    @include('member.application._steps', ['current' => 'personal'])

    <form method="POST" action="{{ route('member.application.personal.update') }}" novalidate>
        @csrf
        @method('PUT')

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ __('membership.application.steps.personal') }}</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label">{{ __('membership.fields.full_name') }}</label>
                        <input id="full_name" name="full_name" type="text" maxlength="150" autocomplete="name"
                               value="{{ old('full_name', $member->full_name ?? $user->name) }}" @class(['form-control', 'is-invalid' => $errors->has('full_name')])>
                        <x-field-error name="full_name" />
                    </div>
                    <div class="col-md-6">
                        <label for="father_or_husband_name" class="form-label">{{ __('membership.fields.father_or_husband_name') }}</label>
                        <input id="father_or_husband_name" name="father_or_husband_name" type="text" maxlength="150"
                               value="{{ old('father_or_husband_name', $member->father_or_husband_name) }}" @class(['form-control', 'is-invalid' => $errors->has('father_or_husband_name')])>
                        <x-field-error name="father_or_husband_name" />
                    </div>
                    <div class="col-md-6">
                        <label for="date_of_birth" class="form-label">{{ __('membership.fields.date_of_birth') }}</label>
                        <input id="date_of_birth" name="date_of_birth" type="date" max="{{ now(config('eams.display_timezone'))->subDay()->format('Y-m-d') }}"
                               value="{{ old('date_of_birth', $member->date_of_birth?->format('Y-m-d')) }}" @class(['form-control', 'is-invalid' => $errors->has('date_of_birth')])>
                        <x-field-error name="date_of_birth" />
                    </div>
                    <div class="col-md-6">
                        <label for="gender_option_id" class="form-label">{{ __('membership.fields.gender') }}</label>
                        <select id="gender_option_id" name="gender_option_id" @class(['form-select', 'is-invalid' => $errors->has('gender_option_id')])>
                            <option value="">{{ __('membership.application.select') }}</option>
                            @foreach ($options['gender'] as $option)
                                <option value="{{ $option->id }}" @selected((string) old('gender_option_id', $member->gender_option_id) === (string) $option->id)>{{ $option->localized('name') }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="gender_option_id" />
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ __('membership.application.account_details') }}</div>
            <div class="card-body">
                <dl class="row mb-1">
                    <dt class="col-sm-4">{{ __('membership.fields.mobile') }}</dt>
                    <dd class="col-sm-8">
                        {{ $user->mobile }}
                        <span @class(['badge ms-1', 'text-bg-success' => $user->mobile_verified_at, 'text-bg-secondary' => ! $user->mobile_verified_at])>
                            {{ $user->mobile_verified_at ? __('membership.application.mobile_verified') : __('membership.application.mobile_not_verified') }}
                        </span>
                    </dd>
                    <dt class="col-sm-4">{{ __('membership.fields.email') }}</dt>
                    <dd class="col-sm-8">{{ $user->email }}</dd>
                </dl>
                <p class="small text-secondary mb-0">{{ __('membership.application.account_details_note') }}</p>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="address" class="form-label">{{ __('membership.fields.address') }}</label>
                        <textarea id="address" name="address" rows="3" maxlength="500" autocomplete="street-address"
                                  @class(['form-control', 'is-invalid' => $errors->has('address')])>{{ old('address', $address?->address) }}</textarea>
                        <x-field-error name="address" />
                    </div>
                    <div class="col-md-4">
                        <label for="pin_code" class="form-label">{{ __('membership.fields.pin_code') }}</label>
                        <input id="pin_code" name="pin_code" type="text" inputmode="numeric" maxlength="6" autocomplete="postal-code"
                               value="{{ old('pin_code', $address?->pin_code) }}" @class(['form-control', 'is-invalid' => $errors->has('pin_code')])>
                        <x-field-error name="pin_code" />
                        @if ($address?->pin_code && ! $errors->has('pin_code'))
                            <div class="form-text">
                                @if ($pinMatches->count() === 1)
                                    @php($pin = $pinMatches->first())
                                    {{ __('membership.application.pin_found', ['place' => $pin->parent->label().', '.$pin->parent->parent->label()]) }}
                                @elseif ($pinMatches->count() > 1)
                                    {{ __('membership.application.pin_multiple') }}
                                @else
                                    {{ __('membership.application.pin_unknown_warning') }}
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3">
                    @foreach (['education_qualification', 'profession'] as $list)
                        @php($field = $list.'_option_id')
                        <div class="col-md-6">
                            <label for="{{ $field }}" class="form-label">{{ __('membership.fields.'.$list) }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" @class(['form-select', 'is-invalid' => $errors->has($field)])>
                                <option value="">{{ __('membership.application.select') }}</option>
                                @foreach ($options[$list] as $option)
                                    <option value="{{ $option->id }}" @selected((string) old($field, $member->{$field}) === (string) $option->id)>{{ $option->localized('name') }}</option>
                                @endforeach
                            </select>
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label for="institution_name" class="form-label">{{ __('membership.fields.institution_name') }}</label>
                        <input id="institution_name" name="institution_name" type="text" maxlength="200" autocomplete="organization"
                               value="{{ old('institution_name', $member->institution_name) }}" @class(['form-control', 'is-invalid' => $errors->has('institution_name')])>
                        <x-field-error name="institution_name" />
                    </div>
                    <div class="col-md-6">
                        <label for="designation_option_id" class="form-label">{{ __('membership.fields.designation') }}</label>
                        <select id="designation_option_id" name="designation_option_id" @class(['form-select', 'is-invalid' => $errors->has('designation_option_id')])>
                            <option value="">{{ __('membership.application.select') }}</option>
                            @foreach ($options['designation'] as $option)
                                <option value="{{ $option->id }}" @selected((string) old('designation_option_id', $member->designation_option_id) === (string) $option->id)>{{ $option->localized('name') }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="designation_option_id" />
                    </div>
                    <div class="col-md-6">
                        <label for="designation_other" class="form-label">{{ __('membership.fields.designation_other') }}</label>
                        <input id="designation_other" name="designation_other" type="text" maxlength="150" aria-describedby="designation-other-help"
                               value="{{ old('designation_other', $member->designation_other) }}" @class(['form-control', 'is-invalid' => $errors->has('designation_other')])>
                        <div id="designation-other-help" class="form-text">{{ __('membership.application.designation_other_help') }}</div>
                        <x-field-error name="designation_other" />
                    </div>
                    <div class="col-md-6">
                        <label for="experience_years" class="form-label">{{ __('membership.fields.experience_years') }}</label>
                        <input id="experience_years" name="experience_years" type="number" min="0" max="{{ (int) config('eams.registration.experience_max_years') }}" step="1"
                               aria-describedby="experience-help" value="{{ old('experience_years', $member->experience_years) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('experience_years')])>
                        <div id="experience-help" class="form-text">{{ __('membership.application.experience_help') }}</div>
                        <x-field-error name="experience_years" />
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" name="next" value="1" class="btn btn-primary">{{ __('membership.application.save_continue') }}</button>
            <button type="submit" name="next" value="0" class="btn btn-outline-secondary">{{ __('membership.application.save_draft') }}</button>
        </div>
    </form>
</x-layouts.member>
