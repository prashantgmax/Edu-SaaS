<?php

namespace App\Services\Voters;

use App\Enums\MembershipStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Member;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Models\VoterParticipation;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Support\Elections\VoterLists;
use App\Support\Elections\VoterRules;
use Illuminate\Database\Eloquent\Model;

/**
 * The authorized change after the freeze (SRS §10): permission, reason, second
 * person, new version, audit trail. Single members are added or removed; the
 * result of the election's rules is shown next to each of them, and an
 * addition may differ from it — that is what the authorization is for. Only
 * Approved members can be added. Not possible once voting begins (BD-61).
 */
final class AmendVoterListAction implements ApprovableAction
{
    public const KEY = 'voter_list_amend';

    /** Technical limit per request. */
    public const MAX_MEMBERS = 200;

    public function __construct(private readonly VoterListService $lists, private readonly AuditLogger $audit) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function subjectClass(): string
    {
        return VoterListVersion::class;
    }

    public function electionId(Model $subject): ?int
    {
        return (int) $subject->election_id;
    }

    public function label(Model $subject): string
    {
        return __('voters.version_label', ['number' => $subject->version_number, 'election' => (string) $subject->election()->first()?->localized('name')]);
    }

    /**
     * @return list<string>
     */
    public static function blockers(VoterListVersion $version): array
    {
        $blockers = [];
        $election = Election::query()->findOrFail($version->election_id);

        if ($version->status !== VoterListVersion::STATUS_FROZEN) {
            $blockers[] = 'voters.blockers.not_frozen';
        }
        if (! VoterListService::mayPrepare($election)) {
            $blockers[] = 'voters.blockers.election_status';
        }
        if (VoterListService::votingStartPassed($election)) {
            $blockers[] = 'voters.blockers.voting_started';
        }
        if (VoterParticipation::query()->where('election_id', $election->getKey())->exists()) {
            $blockers[] = 'voters.blockers.election_status';
        }

        return array_values(array_unique($blockers));
    }

    public function state(Model $subject): array
    {
        /** @var VoterListVersion $subject */
        $election = Election::query()->findOrFail($subject->election_id);

        return [
            'status' => $subject->status,
            'version' => $subject->version_number,
            'eligible' => $subject->eligible_count,
            'excluded' => $subject->excluded_count,
            'content_hash' => $subject->content_hash,
            'voting_starts_at' => $election->voting_starts_at,
        ];
    }

    /**
     * Accepts member ids, or the rows of an earlier result.
     */
    public function validate(Model $subject, array $proposed): array
    {
        /** @var VoterListVersion $subject */
        $blockers = self::blockers($subject);
        if ($blockers !== []) {
            throw new AdminActionDenied($blockers[0]);
        }
        if (! VoterListService::isIntact($subject)) {
            throw new AdminActionDenied('voters.errors.changed');
        }

        $add = self::ids($proposed['add'] ?? []);
        $remove = self::ids($proposed['remove'] ?? []);
        if ($add === [] && $remove === []) {
            throw new AdminActionDenied('voters.errors.nothing_to_amend');
        }
        if (array_intersect($add, $remove) !== [] || count($add) + count($remove) > self::MAX_MEMBERS) {
            throw new AdminActionDenied('voters.errors.amendment_invalid');
        }

        $members = Member::query()->whereIn('id', [...$add, ...$remove])->with('memberships.payments.paymentTransaction')->get()->keyBy('id');
        $eligible = VoterEligibility::query()->where('voter_list_version_id', $subject->getKey())->where('is_eligible', true)
            ->whereIn('member_id', [...$add, ...$remove])->pluck('member_id')->flip();

        foreach ($add as $id) {
            if ($members->get($id)?->status !== MembershipStatus::Approved || $members->get($id)->membership_id === null) {
                throw new AdminActionDenied('voters.errors.add_not_approved');
            }
            if ($eligible->has($id)) {
                throw new AdminActionDenied('voters.errors.add_already_listed');
            }
        }
        foreach ($remove as $id) {
            if (! $eligible->has($id)) {
                throw new AdminActionDenied('voters.errors.remove_not_listed');
            }
        }

        $rules = VoterRules::fromArray($subject->rules_snapshot);
        $onCutoff = VoterListService::statusesOnCutoff([...$add, ...$remove], $rules);
        $candidates = Candidate::query()->where('election_id', $subject->election_id)->where('status', Candidate::STATUS_APPROVED)->pluck('member_id')->flip();
        $row = fn (int $id): array => [
            'member_id' => $id,
            'membership_id' => $members->get($id)->membership_id,
            'name' => $members->get($id)->full_name,
            'rules' => VoterEligibilityCheck::exclusionReason($members->get($id), $rules, $onCutoff[$id] ?? null, $candidates->has($id)),
        ];

        return ['add' => array_map($row, $add), 'remove' => array_map($row, $remove)];
    }

    public function changes(array $before, array $proposed): array
    {
        $lines = fn (array $rows): string => collect($rows)->map(fn ($row): string => ($row['membership_id'] ?? '—').' '.($row['name'] ?? '—').' — '
            .__('voters.by_rules', ['result' => ($row['rules'] ?? null) === null ? __('voters.eligible') : __('voters.reasons.'.$row['rules'])]))->implode("\n");

        $rows = [
            ['label' => __('voters.version'), 'old' => (string) ($before['version'] ?? ''), 'new' => __('voters.new_version')],
            ['label' => __('voters.eligible'), 'old' => (string) ($before['eligible'] ?? 0), 'new' => (string) ((int) ($before['eligible'] ?? 0) + count($proposed['add'] ?? []) - count($proposed['remove'] ?? []))],
        ];
        foreach (['add', 'remove'] as $side) {
            if (($proposed[$side] ?? []) !== []) {
                $rows[] = ['label' => __('voters.amend.'.$side), 'old' => null, 'new' => $lines($proposed[$side])];
            }
        }

        return $rows;
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var VoterListVersion $subject */
        // Serializes with the opening of voting.
        $election = Election::query()->whereKey($subject->election_id)->lockForUpdate()->firstOrFail();
        if (! VoterListService::mayPrepare($election) || VoterListService::votingStartPassed($election)) {
            throw new AdminActionDenied('voters.blockers.voting_started');
        }

        $by = $context->checker ?? $context->maker;
        $version = $this->lists->amend($subject, $election, self::ids($proposed['add']), self::ids($proposed['remove']), $context->reason, $context->maker, $by);

        $this->audit->record('voters', 'voter_list.amended', $version,
            old: VoterLists::headline($subject),
            new: VoterListService::summary($version) + [
                'added' => array_column((array) $proposed['add'], 'membership_id'),
                'removed' => array_column((array) $proposed['remove'], 'membership_id'),
            ],
            reason: $context->reason, electionId: $subject->election_id, actor: $by);
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $values): array
    {
        $ids = array_map(fn (mixed $value): int => (int) (is_array($value) ? ($value['member_id'] ?? 0) : $value), is_array($values) ? array_values($values) : []);
        $ids = array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));
        sort($ids);

        return $ids;
    }
}
