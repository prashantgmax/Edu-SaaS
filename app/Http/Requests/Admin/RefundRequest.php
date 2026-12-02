<?php

namespace App\Http\Requests\Admin;

use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Record a refund (payments.refund_record). Refunds are recorded only (BD-11).
 */
class RefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('payments.refund_record') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['amount', 'reason', 'gateway_refund_id'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! Money::isValid($value)) {
                    $fail('validation.money')->translate();
                }
            }],
            'reason' => ['required', 'string', 'max:1000'],
            'gateway_refund_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => __('payments.admin.refund_amount'),
            'reason' => __('payments.admin.refund_reason'),
            'gateway_refund_id' => __('payments.admin.gateway_refund_id'),
        ];
    }
}
