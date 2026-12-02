<?php

namespace App\Http\Requests\Member;

use App\Models\ElectionPosition;
use App\Support\Html\ManifestoHtml;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Nomination form: exactly the six SRS §9 fields (the sixth, the fee, is paid
 * after submission). Which fields must be filled is configurable (BD-52).
 * Eligibility, window and duplicates: NominationService.
 */
class NominationRequest extends FormRequest
{
    private const EXTENSIONS = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'application/pdf' => ['pdf']];

    public function authorize(): bool
    {
        return $this->user('web') !== null;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        if (is_string($this->input('manifesto'))) {
            $data['manifesto'] = ManifestoHtml::fromInput($this->input('manifesto'));
        }
        if (is_string($this->input('candidate_introduction'))) {
            $data['candidate_introduction'] = trim(str_replace(["\r\n", "\r"], "\n", $this->input('candidate_introduction')));
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = (array) config('elections.nomination.required_fields', []);
        $need = fn (string $field): string => in_array($field, $required, true) ? 'required' : 'nullable';
        $limits = (array) config('eams.uploads.nomination_document', []);
        $mimes = (array) ($limits['mime_types'] ?? []);
        $extensions = array_merge(...array_map(fn (string $mime): array => self::EXTENSIONS[$mime] ?? [], $mimes ?: ['none']));

        return [
            'election_id' => ['bail', 'required', 'integer'],
            'election_position_id' => ['bail', 'required', 'integer', Rule::exists('election_positions', 'id')->where('election_id', $this->integer('election_id'))],
            'manifesto' => ['bail', $need('manifesto'), 'string', function (string $attribute, mixed $value, Closure $fail) use ($need): void {
                $length = mb_strlen(ManifestoHtml::text((string) $value));
                $max = (int) config('elections.nomination.manifesto_max_characters', 10000);
                if ($length === 0 && $need('manifesto') === 'required') {
                    $fail(__('validation.required', ['attribute' => __('nominations.fields.manifesto')]));
                } elseif ($length > $max) {
                    $fail(__('nominations.errors.too_long', ['attribute' => __('nominations.fields.manifesto'), 'max' => $max]));
                }
            }],
            'candidate_introduction' => ['bail', $need('candidate_introduction'), 'string', 'max:'.(int) config('elections.nomination.introduction_max_characters', 2000), 'regex:/^(?:[^\p{Cc}]|\n)*$/u'],
            'documents' => ['bail', $need('documents'), 'array', 'max:'.(int) ($limits['max_files'] ?? 5)],
            'documents.*' => ['required', 'file', 'max:'.(int) ($limits['max_kb'] ?? 5120), 'mimetypes:'.implode(',', $mimes), 'extensions:'.implode(',', $extensions)],
        ];
    }

    public function contest(): ElectionPosition
    {
        return ElectionPosition::query()->with(['election', 'position'])->findOrFail((int) $this->validated('election_position_id'));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'election_id' => __('nominations.fields.election'),
            'election_position_id' => __('nominations.fields.post'),
            'manifesto' => __('nominations.fields.manifesto'),
            'candidate_introduction' => __('nominations.fields.candidate_introduction'),
            'documents' => __('nominations.fields.documents'),
            'documents.*' => __('nominations.fields.documents'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limits = (array) config('eams.uploads.nomination_document', []);

        return [
            'election_position_id.exists' => __('nominations.errors.post_unavailable'),
            'documents.max' => __('nominations.errors.too_many_documents', ['max' => (int) ($limits['max_files'] ?? 5)]),
            'documents.*.mimetypes' => __('membership.upload.errors.type'),
            'documents.*.extensions' => __('membership.upload.errors.type'),
            'documents.*.max' => __('membership.upload.errors.size', ['kb' => (int) ($limits['max_kb'] ?? 0)]),
        ];
    }
}
