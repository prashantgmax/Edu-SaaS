<?php

namespace App\Http\Requests\Admin;

use App\Models\Location;
use App\Rules\SafeLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a state / district / PIN code, or rename a state / district.
 * The level follows from the parent: none → state, state → district,
 * district → PIN code.
 */
class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('locations.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name_en', 'name_hi', 'pin_code'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * The level being created or edited.
     */
    public function level(): ?string
    {
        $location = $this->route('location');
        if ($location instanceof Location) {
            return $location->level;
        }

        return Location::levelUnder($this->parentLocation());
    }

    public function parentLocation(): ?Location
    {
        $id = $this->input('parent_id');

        return is_numeric($id) ? Location::query()->find((int) $id) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];

        if (! $this->route('location') instanceof Location) {
            $rules['parent_id'] = ['nullable', 'integer', Rule::exists('locations', 'id')->whereNull('deleted_at')
                ->whereIn('level', [Location::LEVEL_STATE, Location::LEVEL_DISTRICT])];
        }

        if ($this->level() === Location::LEVEL_PIN_CODE) {
            $rules['pin_code'] = ['required', 'string', 'regex:'.Location::PIN_PATTERN];
        } else {
            $rules['name_en'] = ['required', 'string', 'max:150', new SafeLabel];
            $rules['name_hi'] = ['nullable', 'string', 'max:150', new SafeLabel];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'parent_id' => __('admin.locations.parent'),
            'name_en' => __('admin.locations.name_en'),
            'name_hi' => __('admin.locations.name_hi'),
            'pin_code' => __('admin.locations.pin_code'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['pin_code.regex' => __('admin.locations.pin_format')];
    }
}
