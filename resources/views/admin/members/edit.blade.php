<x-layouts.admin :title="__('members.correct')">
    <h1 class="h4 mb-1">{{ __('members.correct') }}</h1>
    <p class="text-secondary small">{{ $member->full_name }} · <span class="font-monospace">{{ $member->membership_id ?? $member->registration_reference }}</span></p>
    <p class="text-secondary small">{{ __('members.correct_intro') }}</p>

    <form method="POST" action="{{ route('admin.members.update', $member) }}" novalidate>
        @csrf
        @method('PUT')

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3">
                    @foreach (['full_name' => 150, 'father_or_husband_name' => 150] as $field => $max)
                        <div class="col-md-6">
                            <label for="{{ $field }}" class="form-label">{{ __('membership.fields.'.$field) }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ $max }}" value="{{ old($field, $values[$field]) }}" @class(['form-control', 'is-invalid' => $errors->has($field)])>
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label for="date_of_birth" class="form-label">{{ __('membership.fields.date_of_birth') }}</label>
                        <input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth', $values['date_of_birth']) }}" @class(['form-control', 'is-invalid' => $errors->has('date_of_birth')])>
                        <x-field-error name="date_of_birth" />
                    </div>
                    @foreach ($options as $field => $list)
                        <div class="col-md-6">
                            <label for="{{ $field }}" class="form-label">{{ __('membership.fields.'.\Illuminate\Support\Str::beforeLast($field, '_option_id')) }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" @class(['form-select', 'is-invalid' => $errors->has($field)])>
                                <option value="">{{ __('membership.application.select') }}</option>
                                @foreach ($list as $option)
                                    <option value="{{ $option->id }}" @selected((string) old($field, $values[$field]) === (string) $option->id)>{{ $option->localized('name') }}</option>
                                @endforeach
                            </select>
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                    @foreach (['designation_other' => 150, 'institution_name' => 200] as $field => $max)
                        <div class="col-md-6">
                            <label for="{{ $field }}" class="form-label">{{ __('membership.fields.'.$field) }}</label>
                            <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ $max }}" value="{{ old($field, $values[$field]) }}" @class(['form-control', 'is-invalid' => $errors->has($field)])>
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label for="experience_years" class="form-label">{{ __('membership.fields.experience_years') }}</label>
                        <input id="experience_years" name="experience_years" type="number" min="0" max="{{ (int) config('eams.registration.experience_max_years') }}" step="1" value="{{ old('experience_years', $values['experience_years']) }}" @class(['form-control', 'is-invalid' => $errors->has('experience_years')])>
                        <x-field-error name="experience_years" />
                    </div>
                    <div class="col-md-8">
                        <label for="address" class="form-label">{{ __('membership.fields.address') }}</label>
                        <textarea id="address" name="address" rows="3" maxlength="500" @class(['form-control', 'is-invalid' => $errors->has('address')])>{{ old('address', $values['address']) }}</textarea>
                        <x-field-error name="address" />
                    </div>
                    <div class="col-md-4">
                        <label for="pin_code" class="form-label">{{ __('membership.fields.pin_code') }}</label>
                        <input id="pin_code" name="pin_code" type="text" inputmode="numeric" maxlength="6" value="{{ old('pin_code', $values['pin_code']) }}" @class(['form-control', 'is-invalid' => $errors->has('pin_code')])>
                        <x-field-error name="pin_code" />
                    </div>
                    <div class="col-12">
                        <label for="reason" class="form-label">{{ __('members.reason') }}</label>
                        <textarea id="reason" name="reason" rows="2" maxlength="1000" required @class(['form-control', 'is-invalid' => $errors->has('reason')])>{{ old('reason') }}</textarea>
                        <x-field-error name="reason" />
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
            <a href="{{ route('admin.members.show', $member) }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
