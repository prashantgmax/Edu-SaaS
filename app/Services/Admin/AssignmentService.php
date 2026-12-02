<?php

namespace App\Services\Admin;

use App\Models\AdminAssignment;
use App\Models\Election;
use App\Models\Nomination;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * SRS §3 scoping: Election Officer → ASSIGNED elections only; Verification
 * Officer → ASSIGNED verification tasks only. Manual assignment (the
 * automatic-distribution question is a business decision).
 *
 * Every assignment and revocation is audited. Revoked rows are kept.
 */
final class AssignmentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws AdminActionDenied
     */
    public function assignElectionOfficer(Election $election, User $officer, User $actor, ?string $notes = null): AdminAssignment
    {
        if (! $officer->isActive() || ! $officer->hasRole(Role::ELECTION_OFFICER)) {
            throw new AdminActionDenied('admin.errors.officer_role_required');
        }

        if ($officer->is($actor)) {
            throw new AdminActionDenied('admin.errors.self_action');
        }

        return DB::transaction(function () use ($election, $officer, $actor, $notes): AdminAssignment {
            $exists = AdminAssignment::query()
                ->where('user_id', $officer->getKey())
                ->where('assignment_type', AdminAssignment::TYPE_ELECTION_OFFICER)
                ->where('election_id', $election->getKey())
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new AdminActionDenied('admin.errors.already_assigned');
            }

            $assignment = (new AdminAssignment)->forceFill([
                'user_id' => $officer->getKey(),
                'assignment_type' => AdminAssignment::TYPE_ELECTION_OFFICER,
                'election_id' => $election->getKey(),
                'assigned_by_user_id' => $actor->getKey(),
                'assigned_at' => now(),
                'notes' => $notes,
            ]);
            $assignment->save();

            $this->audit->record('assignments', 'election_officer.assigned', $election,
                new: ['officer_user_id' => $officer->getKey(), 'officer_name' => $officer->name, 'assignment_id' => $assignment->getKey()],
                reason: $notes, electionId: $election->getKey(), actor: $actor);

            return $assignment;
        });
    }

    /**
     * Assign one verification task (a membership application, or a nomination
     * for document review) to a Verification Officer.
     *
     * @throws AdminActionDenied
     */
    public function assignVerificationTask(Model $subject, string $type, User $officer, User $actor): AdminAssignment
    {
        if (! in_array($type, [AdminAssignment::TYPE_MEMBER_VERIFICATION, AdminAssignment::TYPE_NOMINATION_REVIEW], true)) {
            throw new AdminActionDenied('admin.errors.invalid_assignment');
        }

        if (! $officer->isActive() || ! $officer->hasRole(Role::VERIFICATION_OFFICER)) {
            throw new AdminActionDenied('admin.errors.verifier_role_required');
        }

        return DB::transaction(function () use ($subject, $type, $officer, $actor): AdminAssignment {
            $exists = $this->taskQuery($officer, $subject, $type)->lockForUpdate()->exists();
            if ($exists) {
                throw new AdminActionDenied('admin.errors.already_assigned');
            }

            // Nominations carry an election; membership applications do not.
            $electionId = $subject->getAttributes()['election_id'] ?? null;

            $assignment = (new AdminAssignment)->forceFill([
                'user_id' => $officer->getKey(),
                'assignment_type' => $type,
                'election_id' => $electionId,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'assigned_by_user_id' => $actor->getKey(),
                'assigned_at' => now(),
            ]);
            $assignment->save();

            $this->audit->record('assignments', "{$type}.assigned", $subject,
                new: ['officer_user_id' => $officer->getKey(), 'officer_name' => $officer->name, 'assignment_id' => $assignment->getKey()],
                electionId: $electionId === null ? null : (int) $electionId, actor: $actor);

            return $assignment;
        });
    }

    public function revoke(AdminAssignment $assignment, User $actor, ?string $reason = null): void
    {
        if ($assignment->revoked_at !== null) {
            return;
        }

        $assignment->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $actor->getKey()])->save();

        $this->audit->record('assignments', "{$assignment->assignment_type}.revoked", $assignment,
            old: ['officer_user_id' => $assignment->user_id], reason: $reason,
            electionId: $assignment->election_id, actor: $actor);
    }

    /**
     * The task is done or no longer needed: the officers' access to it ends.
     */
    public function closeTasks(Model $subject, string $type, User $actor, string $reason): void
    {
        AdminAssignment::query()
            ->where('assignment_type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->whereNull('revoked_at')
            ->get()
            ->each(fn (AdminAssignment $assignment) => $this->revoke($assignment, $actor, $reason));
    }

    /**
     * Nominations the user may see: all for Super Admin, those of assigned
     * elections for an Election Officer, assigned review tasks for a
     * Verification Officer, none otherwise.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Nomination>
     */
    public function scopedNominations(User $user)
    {
        $query = Nomination::query();

        return match (true) {
            $user->isSuperAdmin() => $query,
            $user->hasRole(Role::ELECTION_OFFICER) => $query->whereIn('election_id', $this->scopedElections($user)->select('id')),
            $user->hasRole(Role::VERIFICATION_OFFICER) => $query->whereIn('id', AdminAssignment::query()
                ->select('subject_id')
                ->where('user_id', $user->getKey())
                ->where('assignment_type', AdminAssignment::TYPE_NOMINATION_REVIEW)
                ->where('subject_type', (new Nomination)->getMorphClass())
                ->whereNull('revoked_at')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function isElectionOfficerFor(User $user, int $electionId): bool
    {
        return $user->hasRole(Role::ELECTION_OFFICER)
            && AdminAssignment::query()
                ->where('user_id', $user->getKey())
                ->where('assignment_type', AdminAssignment::TYPE_ELECTION_OFFICER)
                ->where('election_id', $electionId)
                ->whereNull('revoked_at')
                ->exists();
    }

    public function isAssignedTask(User $user, Model $subject, string $type): bool
    {
        return $user->hasRole(Role::VERIFICATION_OFFICER) && $this->taskQuery($user, $subject, $type)->exists();
    }

    /**
     * Elections the user may see: every election for Super Admin, the
     * assigned ones for an Election Officer, none otherwise.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Election>
     */
    public function scopedElections(User $user)
    {
        $query = Election::query();

        if ($user->isSuperAdmin()) {
            return $query;
        }

        if (! $user->hasRole(Role::ELECTION_OFFICER)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('id', AdminAssignment::query()
            ->select('election_id')
            ->where('user_id', $user->getKey())
            ->where('assignment_type', AdminAssignment::TYPE_ELECTION_OFFICER)
            ->whereNull('revoked_at'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<AdminAssignment>
     */
    private function taskQuery(User $user, Model $subject, string $type)
    {
        return AdminAssignment::query()
            ->where('user_id', $user->getKey())
            ->where('assignment_type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->whereNull('revoked_at');
    }
}
