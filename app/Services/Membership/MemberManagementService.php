<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Suspend / reactivate and profile correction (SRS §5; roadmap Phase 10).
 * Authorization (permission + scope) is MemberPolicy's job.
 *
 * Mobile and email are the account's verified sign-in details and are not
 * corrected here. Re-verification after a correction is undecided (BD-07):
 * every correction is audited with old and new values and changes no status.
 */
final class MemberManagementService
{
    /** Fields a member could ever be allowed to edit themselves (BD-07). */
    public const SELF_EDITABLE_POOL = [
        'address', 'pin_code', 'education_qualification_option_id', 'profession_option_id',
        'institution_name', 'designation_option_id', 'experience_years',
    ];

    public function __construct(
        private readonly MembershipStatusMachine $status,
        private readonly MemberProfileWriter $profile,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AdminActionDenied
     */
    public function suspend(Member $member, string $reason, User $actor): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AdminActionDenied('members.errors.reason_required');
        }

        $this->move($member, MembershipStatus::Approved, MembershipStatus::Suspended, 'member.suspended', $reason, $actor);
    }

    /**
     * @throws AdminActionDenied
     */
    public function reactivate(Member $member, ?string $reason, User $actor): void
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);
        $this->move($member, MembershipStatus::Suspended, MembershipStatus::Approved, 'member.reactivated', $reason, $actor);
    }

    /**
     * Correction by an administrator (members.edit).
     *
     * @param  array<string, mixed>  $data  complete validated profile fields
     * @return list<string> changed fields
     *
     * @throws AdminActionDenied
     */
    public function correct(Member $member, array $data, string $reason, User $actor): array
    {
        return $this->applyCorrection($member, $data, 'member.profile_corrected', $reason, $actor);
    }

    /**
     * Fields members may edit themselves: none until the organization decides.
     *
     * @return list<string>
     */
    public static function selfEditableFields(): array
    {
        $fields = array_values(array_intersect(self::SELF_EDITABLE_POOL, (array) config('eams.membership.self_editable_fields', [])));

        // C-24: the free text belongs to the designation.
        return in_array('designation_option_id', $fields, true) ? [...$fields, 'designation_other'] : $fields;
    }

    /**
     * Correction by the member; anything outside the allowed fields is ignored.
     *
     * @param  array<string, mixed>  $data
     * @return list<string> changed fields
     *
     * @throws AdminActionDenied
     */
    public function correctOwn(Member $member, array $data, User $user): array
    {
        if ($member->user_id !== $user->getKey()) {
            throw new AdminActionDenied('members.errors.not_yours');
        }

        // Only approved members; an application under verification must not change underneath the verifier.
        if ($member->status !== MembershipStatus::Approved) {
            throw new AdminActionDenied('members.errors.self_edit_off');
        }

        $allowed = array_intersect_key($data, array_flip(self::selfEditableFields()));
        if ($allowed === []) {
            throw new AdminActionDenied('members.errors.self_edit_off');
        }

        return $this->applyCorrection($member, $allowed, 'member.profile_self_edited', null, $user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     *
     * @throws AdminActionDenied
     */
    private function applyCorrection(Member $member, array $data, string $action, ?string $reason, User $actor): array
    {
        return DB::transaction(function () use ($member, $data, $action, $reason, $actor): array {
            $locked = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, [MembershipStatus::Draft, MembershipStatus::Rejected], true)) {
                throw new AdminActionDenied('members.errors.not_correctable');
            }

            $before = $this->profile->read($locked);
            $this->profile->write($locked, array_replace($before, $data));
            $after = $this->profile->read($locked->refresh());

            $changed = array_keys(array_filter($after, fn (mixed $value, string $field): bool => (string) $value !== (string) $before[$field], ARRAY_FILTER_USE_BOTH));
            if ($changed !== []) {
                $only = array_flip($changed);
                $this->audit->record('members', $action, $locked,
                    old: $this->profile->readable(array_intersect_key($before, $only)),
                    new: $this->profile->readable(array_intersect_key($after, $only)),
                    reason: $reason, actor: $actor);
            }

            return $changed;
        });
    }

    /**
     * @throws AdminActionDenied
     */
    private function move(Member $member, MembershipStatus $from, MembershipStatus $to, string $action, ?string $reason, User $actor): void
    {
        DB::transaction(function () use ($member, $from, $to, $action, $reason, $actor): void {
            $locked = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== $from || ! MembershipStatusMachine::canMove($from, $to)) {
                throw new AdminActionDenied('members.errors.wrong_status');
            }

            $this->status->transition($locked, $to, $actor, $reason);
            $this->audit->record('members', $action, $locked, old: ['status' => $from->value], new: ['status' => $to->value], reason: $reason, actor: $actor);
        });
    }
}
