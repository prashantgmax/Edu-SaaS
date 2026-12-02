<?php

namespace App\Services\ReferenceData;

use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Membership plans (SRS §7; permission plans.manage).
 *
 * Plan names, the number of plans, fees and validity are business decisions
 * (BD-03, C-12): this service stores exactly what an administrator enters.
 * Fees may be 0.00 (no payment due). No tax is added (BD-10).
 *
 * Every change is audited with before / after values. Members keep the
 * snapshot taken when their membership period started (MembershipPlan::snapshot()),
 * so editing fees here never changes past memberships or payments.
 * The plan code and currency are fixed after creation.
 */
final class MembershipPlanService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated MembershipPlanRequest data
     */
    public function create(array $data, User $actor): MembershipPlan
    {
        return DB::transaction(function () use ($data, $actor): MembershipPlan {
            $plan = (new MembershipPlan)->forceFill($this->editable($data) + [
                'code' => $data['code'],
                'currency' => (string) config('eams.currency', 'INR'),
                'is_active' => true,
            ]);
            $plan->save();

            $this->audit->record('plans', 'plan.created', $plan, new: $this->values($plan), actor: $actor);

            return $plan;
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated MembershipPlanRequest data
     */
    public function update(MembershipPlan $plan, array $data, User $actor): MembershipPlan
    {
        return DB::transaction(function () use ($plan, $data, $actor): MembershipPlan {
            $old = $this->values($plan);

            $plan->forceFill($this->editable($data))->save();

            $new = $this->values($plan);
            if ($old !== $new) {
                $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)));
                $this->audit->record('plans', 'plan.updated', $plan,
                    old: array_intersect_key($old, array_flip($changed)),
                    new: array_intersect_key($new, array_flip($changed)),
                    actor: $actor);
            }

            return $plan;
        });
    }

    public function setActive(MembershipPlan $plan, bool $active, User $actor): void
    {
        if ($plan->is_active === $active) {
            return;
        }

        $plan->forceFill(['is_active' => $active])->save();

        $this->audit->record('plans', $active ? 'plan.activated' : 'plan.deactivated', $plan,
            old: ['is_active' => ! $active], new: ['is_active' => $active], actor: $actor);
    }

    /**
     * @throws AdminActionDenied when any member or membership period refers to the plan
     */
    public function delete(MembershipPlan $plan, User $actor): void
    {
        DB::transaction(function () use ($plan, $actor): void {
            if ($plan->isInUse()) {
                throw new AdminActionDenied('admin.plans.errors.in_use');
            }

            $old = $this->values($plan);
            $plan->delete();

            $this->audit->record('plans', 'plan.deleted', $plan, old: $old, actor: $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function editable(array $data): array
    {
        return [
            'name_en' => $data['name_en'],
            'name_hi' => $data['name_hi'],
            'description_en' => self::blankToNull($data['description_en'] ?? null),
            'description_hi' => self::blankToNull($data['description_hi'] ?? null),
            'registration_fee' => Money::normalize((string) $data['registration_fee']),
            'renewal_fee' => Money::normalize((string) $data['renewal_fee']),
            'validity_months' => isset($data['validity_months']) && $data['validity_months'] !== '' ? (int) $data['validity_months'] : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function values(MembershipPlan $plan): array
    {
        return [
            // Not "code": that key is on the logging redaction list (OTP codes).
            'plan_code' => $plan->code,
            'name_en' => $plan->name_en,
            'name_hi' => $plan->name_hi,
            'description_en' => $plan->description_en,
            'description_hi' => $plan->description_hi,
            'registration_fee' => Money::normalize((string) $plan->registration_fee),
            'renewal_fee' => Money::normalize((string) $plan->renewal_fee),
            'currency' => $plan->currency,
            'validity_months' => $plan->validity_months,
            'sort_order' => $plan->sort_order,
            'is_active' => $plan->is_active,
        ];
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
