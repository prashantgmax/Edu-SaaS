<?php

namespace App\Http\Requests\Admin;

use App\Models\Election;
use App\Support\DateTimeDisplay;
use App\Support\Elections\ElectionRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Election rules form: every value is optional; empty = not decided.
 * Authorization: route middleware.
 */
class ElectionRulesRequest extends FormRequest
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
        $rules = ['rules' => ['array:'.implode(',', array_keys(ElectionRules::CATALOG))], 'posts' => ['array']];
        foreach (ElectionRules::CATALOG as $key => $definition) {
            $rules["rules.{$key}"] = match ($definition['type']) {
                'bool' => ['nullable', 'in:0,1'],
                'int' => ['nullable', 'integer', 'between:0,1200'],
                'choice' => ['nullable', 'string', Rule::in(ElectionRules::OPTIONS[$key])],
                'datetime' => ['nullable', 'string', 'date_format:Y-m-d\TH:i', 'after:2020-01-01T00:00', 'before:2100-01-01T00:00'],
                'text' => ['nullable', 'array:en,hi'],
            };
            if ($definition['type'] === 'text') {
                foreach (['en', 'hi'] as $locale) {
                    $rules["rules.{$key}.{$locale}"] = ['nullable', 'string', 'max:5000', 'regex:/^(?:[^\p{Cc}]|\r?\n)*$/u'];
                }
            }
        }
        $rules['posts.*'] = ['array:en,hi'];
        $rules['posts.*.*'] = ['nullable', 'string', 'max:5000', 'regex:/^(?:[^\p{Cc}]|\r?\n)*$/u'];

        return $rules;
    }

    /**
     * Only rules that were sent (locked ones are not on the form).
     *
     * @return array<string, mixed>
     */
    public function ruleValues(): array
    {
        $values = [];
        foreach ((array) $this->validated('rules', []) as $key => $value) {
            $values[$key] = match (ElectionRules::CATALOG[$key]['type']) {
                'bool' => $value === null ? null : (string) $value === '1',
                'int' => $value === null ? null : (int) $value,
                'datetime' => $value === null ? null : DateTimeDisplay::fromDisplayInput($value),
                'text' => self::text($value),
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Candidate eligibility per post: election position id => text.
     *
     * @return array<int, ?array{en: ?string, hi: ?string}>
     */
    public function postTexts(): array
    {
        $election = $this->route('election');
        $own = $election instanceof Election ? $election->positions()->pluck('id')->all() : [];

        $texts = [];
        foreach ((array) $this->validated('posts', []) as $id => $value) {
            abort_unless(in_array((int) $id, $own, true), 404);
            $texts[(int) $id] = self::text($value);
        }

        return $texts;
    }

    /**
     * @return array{en: ?string, hi: ?string}|null
     */
    private static function text(mixed $value): ?array
    {
        $clean = fn (mixed $text): ?string => is_string($text) && trim($text) !== '' ? trim(str_replace("\r\n", "\n", $text)) : null;
        $en = $clean($value['en'] ?? null);
        $hi = $clean($value['hi'] ?? null);

        return $en === null && $hi === null ? null : ['en' => $en, 'hi' => $hi];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];
        foreach (array_keys(ElectionRules::CATALOG) as $key) {
            $attributes["rules.{$key}"] = __('elections.rules.'.$key);
            foreach (['en', 'hi'] as $locale) {
                $attributes["rules.{$key}.{$locale}"] = __('elections.rules.'.$key);
            }
        }

        return $attributes + ['posts.*.*' => __('elections.rules.candidate_eligibility')];
    }
}
