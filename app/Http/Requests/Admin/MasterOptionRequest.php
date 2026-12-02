<?php

namespace App\Http\Requests\Admin;

use App\Models\MasterOption;
use App\Rules\SafeLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / edit a dropdown master value. Both labels are required (SRS §19
 * bilingual). The code is set once on creation and is unique per type
 * (deleted values included).
 */
class MasterOptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('masters.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn (string $key) => is_string($this->input($key)) ? trim($this->input($key)) : $this->input($key);

        $this->merge([
            'code' => is_string($this->input('code')) ? mb_strtolower(trim($this->input('code'))) : $this->input('code'),
            'name_en' => $trim('name_en'),
            'name_hi' => $trim('name_hi'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name_en' => ['required', 'string', 'max:150', new SafeLabel],
            'name_hi' => ['required', 'string', 'max:150', new SafeLabel],
            'sort_order' => ['nullable', 'integer', 'between:0,65535'],
        ];

        if ($this->route('option') === null) {
            $type = (string) $this->route('type');
            $rules['code'] = ['required', 'string', 'regex:'.MasterOption::CODE_PATTERN,
                Rule::unique('master_options', 'code')->where('type', $type)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('admin.masters.code'),
            'name_en' => __('admin.masters.name_en'),
            'name_hi' => __('admin.masters.name_hi'),
            'sort_order' => __('admin.common.sort_order'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('admin.masters.code_format'),
            'code.unique' => __('admin.masters.code_taken'),
        ];
    }
}
