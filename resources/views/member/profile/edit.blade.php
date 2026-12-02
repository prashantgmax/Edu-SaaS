{{-- Edit Profile (SRS §6): only the fields the organization opened (BD-07, none by default). --}}
<x-layouts.member :title="__('member.menu.edit_profile')">
    <h1 class="h4 mb-3">{{ __('member.menu.edit_profile') }}</h1>

    @if ($fields === [])
        <div class="alert alert-info">{{ __('member.profile.edit_closed') }}</div>
        <a href="{{ route('member.profile.show') }}" class="btn btn-outline-secondary">{{ __('member.menu.profile') }}</a>
    @else
        <p class="text-secondary">{{ __('member.profile.edit_intro') }}</p>
        <form method="POST" action="{{ route('member.profile.update') }}" novalidate style="max-width: 40rem;">
            @csrf
            @method('PUT')
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    @foreach ($fields as $field)
                        <div class="mb-3">
                            <label for="{{ $field }}" class="form-label">{{ __('membership.fields.'.\Illuminate\Support\Str::beforeLast($field, '_option_id')) }}</label>
                            @if (isset($options[$field]))
                                <select id="{{ $field }}" name="{{ $field }}" @class(['form-select', 'is-invalid' => $errors->has($field)])>
                                    <option value="">{{ __('membership.application.select') }}</option>
                                    @foreach ($options[$field] as $option)
                                        <option value="{{ $option->id }}" @selected((string) old($field, $values[$field]) === (string) $option->id)>{{ $option->localized('name') }}</option>
                                    @endforeach
                                </select>
                            @elseif ($field === 'address')
                                <textarea id="address" name="address" rows="3" maxlength="500" @class(['form-control', 'is-invalid' => $errors->has('address')])>{{ old('address', $values['address']) }}</textarea>
                            @elseif ($field === 'experience_years')
                                <input id="experience_years" name="experience_years" type="number" min="0" max="{{ (int) config('eams.registration.experience_max_years') }}" step="1" value="{{ old('experience_years', $values['experience_years']) }}" @class(['form-control', 'is-invalid' => $errors->has('experience_years')])>
                            @else
                                <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="200" value="{{ old($field, $values[$field]) }}" @class(['form-control', 'is-invalid' => $errors->has($field)])>
                            @endif
                            <x-field-error :name="$field" />
                        </div>
                    @endforeach
                </div>
            </div>
            <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
            <a href="{{ route('member.profile.show') }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
        </form>
    @endif
</x-layouts.member>
