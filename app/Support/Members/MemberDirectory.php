<?php

namespace App\Support\Members;

use App\Enums\MembershipStatus;
use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The members an administrator may list, search or export: everyone for a
 * Super Admin, assigned applications for a Verification Officer, nobody
 * otherwise. Drafts are private and never included.
 *
 * C-05: one general search box plus a status filter — no filters on profile
 * details.
 */
final class MemberDirectory
{
    /**
     * @return Builder<Member>
     */
    public static function visibleTo(User $user): Builder
    {
        $query = Member::query()->where('status', '!=', MembershipStatus::Draft);

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereIn('id', AdminAssignment::query()
            ->select('subject_id')
            ->where('user_id', $user->getKey())
            ->where('assignment_type', AdminAssignment::TYPE_MEMBER_VERIFICATION)
            ->where('subject_type', (new Member)->getMorphClass())
            ->whereNull('revoked_at'));
    }

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     * @return Builder<Member>
     */
    public static function search(User $user, array $filters): Builder
    {
        $query = self::visibleTo($user);

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn (Builder $b) => $b->where('full_name', 'like', $like)
                ->orWhere('membership_id', 'like', $like)
                ->orWhere('registration_reference', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->where('mobile', 'like', $like)->orWhere('email', 'like', $like)));
        }

        return $query;
    }

    /**
     * @return list<MembershipStatus>
     */
    public static function statuses(): array
    {
        return array_values(array_filter(MembershipStatus::cases(), fn (MembershipStatus $s) => $s !== MembershipStatus::Draft));
    }
}
