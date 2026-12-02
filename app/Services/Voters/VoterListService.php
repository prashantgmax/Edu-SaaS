<?php

namespace App\Services\Voters;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Member;
use App\Models\MembershipStatusHistory;
use App\Models\User;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\Fingerprint;
use App\Services\Audit\AuditLogger;
use App\Support\Elections\CandidateList;
use App\Support\Elections\VoterRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Voter lists (SRS §10, roadmap Phase 16).
 *
 *  - Every generation is a new version; earlier versions that were not frozen
 *    become superseded. Nothing is edited or deleted.
 *  - Approve → publish → freeze run through the two-person approval
 *    (VoterListStep); after the freeze only an amendment makes a new version.
 *  - The content hash covers rules and every entry; it is checked again at
 *    every step and before voting opens.
 */
final class VoterListService
{
    private const CHUNK = 500;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Voter lists are prepared between the publication of the election and the
     * opening of voting.
     */
    public static function mayPrepare(Election $election): bool
    {
        return $election->status->reached(ElectionStatus::Published) && ! $election->status->reached(ElectionStatus::VotingOpen);
    }

    /**
     * Freezing or amending after the voting start would shorten the voting
     * period for some voters (BD-62, see BD-29).
     */
    public static function votingStartPassed(Election $election): bool
    {
        return config('elections.voter_list.allow_changes_after_voting_start') !== true
            && ($election->voting_starts_at === null || now() >= $election->voting_starts_at);
    }

    /**
     * Why no list can be generated now.
     *
     * @return list<array{key: string, params: array<string, string>}>
     */
    public static function generationBlockers(Election $election): array
    {
        $blockers = [];
        $add = function (string $key, array $params = []) use (&$blockers): void {
            $blockers[] = ['key' => 'voters.blockers.'.$key, 'params' => $params];
        };

        if (! self::mayPrepare($election)) {
            $add('election_status');
        }
        if (VoterListVersion::query()->where('election_id', $election->getKey())->where('status', VoterListVersion::STATUS_FROZEN)->exists()) {
            $add('already_frozen');
        }
        $missing = VoterRules::missing($election);
        foreach ($missing as $rule) {
            $add('rule_missing', ['rule' => 'elections.rules.'.$rule]);
        }
        if ($missing === []) {
            $rules = VoterRules::of($election);
            if ($rules->cutoff->isFuture()) {
                $add('cutoff_in_future');
            }
            if (! $rules->candidatesMayVote && ! CandidateList::isPublished($election)) {
                $add('candidates_not_final');
            }
        }

        return $blockers;
    }

    /**
     * @throws AdminActionDenied
     */
    public function generate(Election $election, User $actor): VoterListVersion
    {
        try {
            return DB::transaction(function () use ($election, $actor): VoterListVersion {
                $locked = Election::query()->whereKey($election->getKey())->sharedLock()->firstOrFail();
                $blockers = self::generationBlockers($locked);
                if ($blockers !== []) {
                    throw new AdminActionDenied($blockers[0]['key']);
                }

                $rules = VoterRules::of($locked);
                $version = $this->newVersion($locked, $rules->toArray(), $actor);
                $this->fill($version, $locked, $rules);

                $superseded = VoterListVersion::query()->where('election_id', $locked->getKey())->whereKeyNot($version->getKey())
                    ->whereIn('status', [VoterListVersion::STATUS_DRAFT, VoterListVersion::STATUS_APPROVED, VoterListVersion::STATUS_PUBLISHED])
                    ->lockForUpdate()->get();
                $superseded->each(fn (VoterListVersion $old) => $old->forceFill(['status' => VoterListVersion::STATUS_SUPERSEDED])->save());

                $this->seal($version);
                $this->audit->record('voters', 'voter_list.generated', $version,
                    new: self::summary($version) + ['rules' => $version->rules_snapshot, 'superseded_versions' => $superseded->pluck('version_number')->all()],
                    electionId: $locked->getKey(), actor: $actor);

                return $version;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AdminActionDenied('voters.errors.already_generating');
        }
    }

    /**
     * A new version from the frozen one with single members added or removed.
     * Called by AmendVoterListAction with the frozen version and the election
     * locked.
     *
     * @param  list<int>  $add
     * @param  list<int>  $remove
     */
    public function amend(VoterListVersion $frozen, Election $election, array $add, array $remove, string $reason, User $maker, User $approvedBy): VoterListVersion
    {
        $frozen->forceFill(['status' => VoterListVersion::STATUS_SUPERSEDED])->save();
        $version = $this->newVersion($election, $frozen->rules_snapshot, $maker, $frozen, $reason);

        $now = now();
        DB::table('voter_eligibility')->insertUsing(
            ['voter_list_version_id', 'member_id', 'is_eligible', 'exclusion_reason', 'snapshot_membership_id', 'snapshot_member_name', 'created_at', 'updated_at'],
            DB::table('voter_eligibility')->where('voter_list_version_id', $frozen->getKey())->whereNotIn('member_id', [...$add, ...$remove])
                ->selectRaw('?, member_id, is_eligible, exclusion_reason, snapshot_membership_id, snapshot_member_name, ?, ?', [$version->getKey(), $now, $now]),
        );
        $rows = Member::query()->whereIn('id', [...$add, ...$remove])->orderBy('id')->get()
            ->map(fn (Member $member): array => $this->row($version, $member, in_array($member->getKey(), $remove, true) ? VoterEligibilityCheck::AMENDMENT : null))->all();
        DB::table('voter_eligibility')->insert($rows);

        $this->seal($version);
        foreach (['approved', 'published', 'frozen'] as $status) {
            $version->forceFill(['status' => $status, "{$status}_at" => $now, "{$status}_by_user_id" => $approvedBy->getKey()])->save();
        }

        return $version;
    }

    /**
     * Digest over the header and every entry, in member order.
     */
    public static function hash(VoterListVersion $version): string
    {
        $context = hash_init('sha256');
        hash_update($context, Fingerprint::of([
            'election_id' => $version->election_id,
            'version' => $version->version_number,
            'rules' => $version->rules_snapshot,
            'parent' => $version->parent_version_id === null ? null : VoterListVersion::query()->whereKey($version->parent_version_id)->value('content_hash'),
        ]));

        foreach (VoterEligibility::query()->where('voter_list_version_id', $version->getKey())->toBase()
            ->select(['member_id', 'is_eligible', 'exclusion_reason', 'snapshot_membership_id', 'snapshot_member_name'])
            ->lazyById(2000, 'member_id') as $entry) {
            hash_update($context, json_encode([(int) $entry->member_id, (bool) $entry->is_eligible, $entry->exclusion_reason, $entry->snapshot_membership_id, $entry->snapshot_member_name], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
        }

        return hash_final($context);
    }

    /**
     * The list is exactly what was generated or amended.
     */
    public static function isIntact(VoterListVersion $version): bool
    {
        return $version->content_hash !== null && hash_equals($version->content_hash, self::hash($version))
            && self::counts($version) === [$version->eligible_count, $version->excluded_count];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(VoterListVersion $version): array
    {
        return ['version' => $version->version_number, 'eligible' => $version->eligible_count, 'excluded' => $version->excluded_count, 'content_hash' => $version->content_hash];
    }

    /**
     * Membership status of these members at the cut-off.
     *
     * @param  array<int, int>  $memberIds
     * @return array<int, MembershipStatus|null>
     */
    public static function statusesOnCutoff(array $memberIds, VoterRules $rules): array
    {
        return MembershipStatusHistory::query()->whereIn('member_id', $memberIds)->where('changed_at', '<=', $rules->cutoff)
            ->orderBy('changed_at')->orderBy('id')->toBase()->get(['member_id', 'to_status'])
            ->pluck('to_status', 'member_id')->map(fn (string $status): ?MembershipStatus => MembershipStatus::tryFrom($status))->all();
    }

    private function newVersion(Election $election, array $rules, User $actor, ?VoterListVersion $parent = null, ?string $reason = null): VoterListVersion
    {
        $version = (new VoterListVersion)->forceFill([
            'election_id' => $election->getKey(),
            'version_number' => (int) VoterListVersion::query()->where('election_id', $election->getKey())->max('version_number') + 1,
            'parent_version_id' => $parent?->getKey(),
            'status' => VoterListVersion::STATUS_DRAFT,
            'reason' => $reason,
            'rules_snapshot' => $rules,
            'generated_at' => now(),
            'generated_by_user_id' => $actor->getKey(),
        ]);
        $version->save();

        return $version;
    }

    /**
     * Everybody who has ever been a member; applicants are not listed.
     */
    private function fill(VoterListVersion $version, Election $election, VoterRules $rules): void
    {
        $candidates = Candidate::query()->where('election_id', $election->getKey())->where('status', Candidate::STATUS_APPROVED)->pluck('member_id')->flip();

        Member::query()->whereNotNull('membership_id')->with('memberships.payments.paymentTransaction')
            ->chunkById(self::CHUNK, function ($members) use ($version, $rules, $candidates): void {
                $onCutoff = self::statusesOnCutoff($members->modelKeys(), $rules);
                DB::table('voter_eligibility')->insert($members->map(fn (Member $member): array => $this->row($version, $member,
                    VoterEligibilityCheck::exclusionReason($member, $rules, $onCutoff[$member->getKey()] ?? null, $candidates->has($member->getKey()))))->all());
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function row(VoterListVersion $version, Member $member, ?string $reason): array
    {
        return [
            'voter_list_version_id' => $version->getKey(),
            'member_id' => $member->getKey(),
            'is_eligible' => $reason === null,
            'exclusion_reason' => $reason,
            'snapshot_membership_id' => $member->membership_id,
            'snapshot_member_name' => $member->full_name,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function seal(VoterListVersion $version): void
    {
        [$eligible, $excluded] = self::counts($version);
        $version->forceFill(['eligible_count' => $eligible, 'excluded_count' => $excluded, 'content_hash' => self::hash($version)])->save();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function counts(VoterListVersion $version): array
    {
        $entries = VoterEligibility::query()->where('voter_list_version_id', $version->getKey());

        return [(clone $entries)->where('is_eligible', true)->count(), (clone $entries)->where('is_eligible', false)->count()];
    }
}
