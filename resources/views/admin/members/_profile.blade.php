{{-- SRS §4.1 fields 1–13 of a member: for the member, and for administrators who may see the record. --}}
@php
    $address = $member->address;
    $designation = $member->designation?->code === 'other' && $member->designation_other ? $member->designation_other : $member->designation?->localized('name');
    $pin = $address?->location;
    $rows = [
        'full_name' => $member->full_name,
        'father_or_husband_name' => $member->father_or_husband_name,
        'date_of_birth' => $member->date_of_birth?->format((string) config('eams.formats.date', 'd-m-Y')),
        'gender' => $member->gender?->localized('name'),
        'mobile' => $member->user?->mobile,
        'email' => $member->user?->email,
        'address' => $address?->address,
        'pin_code' => $address?->pin_code.($pin ? ' — '.$pin->parent?->label().', '.$pin->parent?->parent?->label() : ''),
        'education_qualification' => $member->educationQualification?->localized('name'),
        'profession' => $member->profession?->localized('name'),
        'institution_name' => $member->institution_name,
        'designation' => $designation,
        'experience_years' => $member->experience_years,
    ];
@endphp
@foreach ($rows as $field => $value)
    <dt class="col-sm-5">{{ __('membership.fields.'.$field) }}</dt>
    <dd class="col-sm-7" style="white-space: pre-line;">{{ ($value === null || $value === '') ? '—' : $value }}</dd>
@endforeach
