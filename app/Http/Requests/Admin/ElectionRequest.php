<?php

namespace App\Http\Requests\Admin;

use App\Models\Election;
use App\Models\ElectionLevel;
use App\Rules\SafeLabel;
use App\Support\DateTimeDisplay;
use App\Support\Elections\ElectionSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create / edit an election: exactly the SRS §8.1 fields. A Draft may be
 * incomplete; completeness is checked when it is published. Dates are entered
 * in the organization's timezone (C-26). Authorization: route middleware.
 */
class ElectionRequest extends FormRequest
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]{2,39}$/';

    private const DATE_FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['code', 'name_en', 'name_hi'] as $key) {
            if (is_string($this->input($key))) {
                $data[$key] = trim((string) preg_replace('/\s+/u', ' ', $this->input($key)));
            }
        }
        foreach (['description_en', 'description_hi', 'rules_en', 'rules_hi'] as $key) {
            if (is_string($this->input($key))) {
                $data[$key] = trim(str_replace(["\r\n", "\r"], "\n", $this->input($key)));
            }
        }
        if (isset($data['code'])) {
            $data['code'] = mb_strtoupper($data['code']);
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = 'regex:/^(?:[^\p{Cc}]|\n)*$/u';

        $rules = [
            'name_en' => ['required', 'string', 'max:200', new SafeLabel],
            'name_hi' => ['required', 'string', 'max:200', new SafeLabel],
            // C-03: active levels only — National.
            'election_level_id' => ['required', 'integer', Rule::in(ElectionLevel::query()->where('is_active', true)->pluck('id')->all())],
            'description_en' => ['nullable', 'string', 'max:5000', $text],
            'description_hi' => ['nullable', 'string', 'max:5000', $text],
            'rules_en' => ['nullable', 'string', 'max:30000', $text],
            'rules_hi' => ['nullable', 'string', 'max:30000', $text],
        ];
        foreach (array_keys(ElectionSchedule::FIELDS) as $field) {
            $rules[$field] = ['nullable', 'string', 'date_format:'.self::DATE_FORMAT, 'after:2020-01-01T00:00', 'before:2100-01-01T00:00'];
        }

        $election = $this->route('election');
        if ($election instanceof Election) {
            // Parts that are locked are not on the form; the service refuses changes to them.
            return array_map(fn (array $fieldRules): array => ['sometimes', ...$fieldRules], $rules);
        }

        return $rules + ['code' => ['required', 'string', 'regex:'.self::CODE_PATTERN, Rule::unique('elections', 'code')]];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(array_keys(ElectionSchedule::FIELDS))) {
                return;
            }
            foreach (ElectionSchedule::problems($this->schedule()) as $field => $earlier) {
                $validator->errors()->add($field, __('elections.errors.order', ['field' => __('elections.fields.'.$field), 'earlier' => __('elections.fields.'.$earlier)]));
            }
        }];
    }

    /**
     * Validated values with the dates as UTC instants; on update, fields that
     * were not sent keep their current value.
     *
     * @return array<string, mixed>
     */
    public function electionData(): array
    {
        $data = array_diff_key($this->validated(), ElectionSchedule::FIELDS) + $this->schedule();

        $election = $this->route('election');
        if ($election instanceof Election) {
            unset($data['code']); // fixed
            $data += $election->only(['name_en', 'name_hi', 'election_level_id', 'description_en', 'description_hi', 'rules_en', 'rules_hi']);
        }

        return $data;
    }

    /**
     * @return array<string, ?\DateTimeInterface>
     */
    private function schedule(): array
    {
        $election = $this->route('election');
        $dates = $election instanceof Election ? ElectionSchedule::of($election) : [];

        foreach (array_keys(ElectionSchedule::FIELDS) as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);
                $dates[$field] = is_string($value) && CarbonImmutable::canBeCreatedFromFormat($value, self::DATE_FORMAT) ? DateTimeDisplay::fromDisplayInput($value) : null;
            }
        }

        return $dates;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['code' => __('admin.elections.code'), 'election_level_id' => __('elections.fields.election_level_id')];
        foreach (['name_en', 'name_hi', 'description_en', 'description_hi', 'rules_en', 'rules_hi', ...array_keys(ElectionSchedule::FIELDS)] as $field) {
            $attributes[$field] = __('elections.fields.'.$field);
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.regex' => __('elections.errors.code_format'), 'code.unique' => __('elections.errors.code_taken')];
    }
}
