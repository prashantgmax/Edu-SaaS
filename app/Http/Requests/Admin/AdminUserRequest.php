<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / update an administrator account. Email is fixed after creation
 * (it is the sign-in identifier); roles are limited to the admin roles.
 */
class AdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admins.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'mobile' => is_string($mobile) && trim($mobile) !== '' ? (PhoneNumber::normalize($mobile) ?? $mobile) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User|null $target */
        $target = $this->route('user');

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'string', 'regex:'.PhoneNumber::E164, Rule::unique('users', 'mobile')->ignore($target?->getKey())],
            'role' => ['required', 'string', Rule::in(Role::query()->where('is_admin_role', true)->pluck('slug')->all())],
        ];

        if ($target === null) {
            $rules['email'] = ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.regex' => __('auth.register.mobile_invalid'),
            'mobile.unique' => __('admin.errors.identifier_taken'),
            'email.unique' => __('admin.errors.identifier_taken'),
        ];
    }
}
