<?php

namespace App\Http\Requests\Admin;

use App\Models\Election;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignElectionOfficerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $election = $this->route('election');

        return $election instanceof Election && ($this->user()?->can('assignOfficers', $election) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
