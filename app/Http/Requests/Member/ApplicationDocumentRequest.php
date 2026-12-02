<?php

namespace App\Http\Requests\Member;

use App\Models\MemberDocument;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Profile photo / identity proof upload (SRS §4.1 fields 14–15). Limits are
 * configurable (config eams.uploads). The type is checked from the content
 * here (mimetypes = sniffed) and again by PrivateFileStore.
 */
class ApplicationDocumentRequest extends FormRequest
{
    private const EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'application/pdf' => ['pdf'],
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function documentType(): string
    {
        return (string) $this->route('type');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $limits = (array) config('eams.uploads.'.$this->documentType(), []);
        $mimes = (array) ($limits['mime_types'] ?? []);
        $extensions = array_merge(...array_map(fn ($m) => self::EXTENSIONS[$m] ?? [], $mimes ?: ['none']));

        $rules = ['required', 'file', 'max:'.(int) ($limits['max_kb'] ?? 2048), 'mimetypes:'.implode(',', $mimes), 'extensions:'.implode(',', $extensions)];

        if ($this->documentType() === MemberDocument::TYPE_PROFILE_PHOTO) {
            $rules[] = sprintf('dimensions:min_width=%d,min_height=%d,max_width=%d,max_height=%d',
                (int) ($limits['min_width'] ?? 1), (int) ($limits['min_height'] ?? 1),
                (int) ($limits['max_width'] ?? 10000), (int) ($limits['max_height'] ?? 10000));
        }

        return ['document' => $rules];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['document' => __('membership.fields.'.$this->documentType())];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limits = (array) config('eams.uploads.'.$this->documentType(), []);

        return [
            'document.mimetypes' => __('membership.upload.errors.type'),
            'document.extensions' => __('membership.upload.errors.type'),
            'document.max' => __('membership.upload.errors.size', ['kb' => (int) ($limits['max_kb'] ?? 0)]),
            'document.dimensions' => __('membership.upload.errors.dimensions'),
            'document.image' => __('membership.upload.errors.type'),
        ];
    }
}
