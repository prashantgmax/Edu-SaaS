<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('identifier') && $this->hasSession()) {
            $this->merge(['identifier' => $this->session()->get('password_reset.identifier')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'digits:'.(int) config('otp.length', 6)],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }
}
