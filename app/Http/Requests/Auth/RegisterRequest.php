<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Account creation (C-13): name, mobile, email, password + consents (C-15).
 * Only these account fields — the 15-field membership application is Phase 6.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'mobile' => is_string($mobile) ? (PhoneNumber::normalize($mobile) ?? $mobile) : $mobile,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'regex:'.PhoneNumber::E164, Rule::unique('users', 'mobile')],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'accept_terms' => ['accepted'],
            'whatsapp_opt_in' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Deliberately vague for existing accounts (no "already registered").
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.unique' => __('auth.register.unavailable'),
            'email.unique' => __('auth.register.unavailable'),
            'mobile.regex' => __('auth.register.mobile_invalid'),
        ];
    }
}
