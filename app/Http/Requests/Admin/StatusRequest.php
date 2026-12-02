<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Activate / deactivate a reference record. Authorization is done by the
 * route middleware of each module.
 */
class StatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
