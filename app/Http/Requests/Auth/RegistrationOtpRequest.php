<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Verify (or resend) the registration OTP. Web takes the mobile from the
 * session; the API sends it in the body.
 */
class RegistrationOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');

        if (($mobile === null || $mobile === '') && $this->hasSession()) {
            $mobile = $this->session()->get('registration.mobile');
        }

        $this->merge(['mobile' => is_string($mobile) ? (PhoneNumber::normalize($mobile) ?? $mobile) : $mobile]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['mobile' => ['required', 'string', 'regex:'.PhoneNumber::E164]];

        if (! $this->routeIs('register.resend', 'api.v1.auth.send-otp')) {
            $rules['code'] = ['required', 'string', 'digits:'.(int) config('otp.length', 6)];
        }

        if ($this->is('api/*') && ! $this->routeIs('api.v1.auth.send-otp')) {
            $rules['device_name'] = ['required', 'string', 'max:100'];
        }

        return $rules;
    }
}
