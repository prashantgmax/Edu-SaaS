<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Location Master CSV upload. The file is read straight from the temporary
 * upload and never stored.
 */
class LocationImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('locations.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file', 'extensions:csv',
                'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel',
                'max:'.(int) config('eams.location_import.max_file_kb', 2048),
            ],
            'dry_run' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => __('admin.locations.import.file')];
    }
}
