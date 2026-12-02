<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Resend from the reset page: take the identifier remembered in the session.
        if (! $this->filled('identifier') && $this->hasSession()) {
            $this->merge(['identifier' => $this->session()->get('password_reset.identifier')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['identifier' => ['required', 'string', 'max:255']];
    }
}
