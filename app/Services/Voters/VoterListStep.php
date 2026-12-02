<?php

namespace App\Services\Voters;

use App\Models\Election;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Support\Elections\VoterLists;
use Illuminate\Database\Eloquent\Model;

/**
 * Approve, publish or freeze the latest voter list version (SRS §10; two
 * people, BD-27). One step at a time, forward only.
 */
abstract class VoterListStep implements ApprovableAction
{
    public const KEY = '';

    public const FROM = '';

    public const TO = '';

    /** Audit action and column prefix: {step}_at, {step}_by_user_id. */
    public const STEP = '';

    public function __construct(private readonly AuditLogger $audit) {}

    public function key(): string
    {
        return static::KEY;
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
     * Why this step is not possible now (translation keys).
     *
     * @return list<string>
     */
    public static function blockers(VoterListVersion $version): array
    {
        $blockers = [];
        $election = Election::query()->findOrFail($version->election_id);

        if ($version->status !== static::FROM) {
            $blockers[] = 'voters.blockers.wrong_status';
        }
        if (! VoterLists::isLatest($version)) {
            $blockers[] = 'voters.blockers.not_latest';
        }
        if (! VoterListService::mayPrepare($election)) {
            $blockers[] = 'voters.blockers.election_status';
        }
        if (! VoterLists::rulesUnchanged($version, $election)) {
            $blockers[] = 'voters.blockers.rules_changed';
        }
        if ($version->eligible_count === 0) {
            $blockers[] = 'voters.blockers.empty';
        }
        if (static::TO === VoterListVersion::STATUS_FROZEN && VoterListService::votingStartPassed($election)) {
            $blockers[] = 'voters.blockers.voting_started';
        }

        return $blockers;
    }

    public function state(Model $subject): array
    {
        /** @var VoterListVersion $subject */
        $election = Election::query()->findOrFail($subject->election_id);

        return [
            'status' => $subject->status,
            'version' => $subject->version_number,
            'latest' => VoterLists::isLatest($subject),
            'eligible' => $subject->eligible_count,
            'excluded' => $subject->excluded_count,
            'reasons' => VoterLists::reasonCounts($subject),
            'content_hash' => $subject->content_hash,
            'rules' => $subject->rules_snapshot,
            'rules_unchanged' => VoterLists::rulesUnchanged($subject, $election),
            'no_longer_approved' => VoterLists::noLongerApproved($subject),
            'voting_starts_at' => $election->voting_starts_at,
        ];
    }

    public function validate(Model $subject, array $proposed): array
    {
        /** @var VoterListVersion $subject */
        $blockers = static::blockers($subject);
        if ($blockers !== []) {
            throw new AdminActionDenied($blockers[0]);
        }
        if (! VoterListService::isIntact($subject)) {
            throw new AdminActionDenied('voters.errors.changed');
        }

        return ['status' => static::TO];
    }

    public function changes(array $before, array $proposed): array
    {
        $label = fn (?string $status): ?string => $status === null ? null : __('voters.statuses.'.$status);
        $rows = [
            ['label' => __('voters.version'), 'old' => null, 'new' => (string) ($before['version'] ?? '')],
            ['label' => __('voters.status'), 'old' => $label($before['status'] ?? null), 'new' => $label($proposed['status'] ?? null)],
            ['label' => __('voters.eligible'), 'old' => null, 'new' => (string) ($before['eligible'] ?? 0)],
            ['label' => __('voters.excluded'), 'old' => null, 'new' => (string) ($before['excluded'] ?? 0)],
        ];
        foreach ((array) ($before['reasons'] ?? []) as $reason => $count) {
            $rows[] = ['label' => __('voters.reasons.'.$reason), 'old' => null, 'new' => (string) $count];
        }
        foreach (VoterLists::readableRules((array) ($before['rules'] ?? [])) as $name => $value) {
            $rows[] = ['label' => $name, 'old' => null, 'new' => $value];
        }
        if ((int) ($before['no_longer_approved'] ?? 0) > 0) {
            $rows[] = ['label' => __('voters.no_longer_approved'), 'old' => null, 'new' => (string) $before['no_longer_approved']];
        }
        $rows[] = ['label' => __('voters.content_hash'), 'old' => null, 'new' => (string) ($before['content_hash'] ?? '')];

        return $rows;
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var VoterListVersion $subject */
        $by = $this->by($context);
        $from = $subject->status;
        $subject->forceFill(['status' => static::TO, static::STEP.'_at' => now(), static::STEP.'_by_user_id' => $by->getKey()])->save();

        $this->audit->record('voters', 'voter_list.'.static::STEP, $subject,
            old: ['status' => $from], new: ['status' => static::TO] + VoterListService::summary($subject),
            reason: $context->reason, electionId: $subject->election_id, actor: $by);
    }

    private function by(ApprovalContext $context): User
    {
        return $context->checker ?? $context->maker;
    }
}
