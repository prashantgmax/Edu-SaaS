<?php

namespace App\Services\Elections;

use App\Enums\ElectionStatus;
use App\Jobs\AnnounceElection;
use App\Models\Election;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Support\DateTimeDisplay;
use App\Support\Elections\ElectionSchedule;
use App\Support\Elections\NominationFee;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Publish / announce an election (SRS §8, §13; two-person approval, BD-27).
 * The fingerprint covers everything that becomes public, so any edit after
 * the request makes it stale.
 */
final class PublishElectionAction implements ApprovableAction
{
    public const KEY = 'election_schedule_publish';

    private const TEXTS = ['code', 'name_en', 'name_hi', 'election_level_id', 'description_en', 'description_hi', 'rules_en', 'rules_hi'];

    public function __construct(private readonly ElectionLifecycle $lifecycle) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function subjectClass(): string
    {
        return Election::class;
    }

    public function electionId(Model $subject): ?int
    {
        return $subject->getKey();
    }

    public function label(Model $subject): string
    {
        return $subject->code.' — '.$subject->localized('name');
    }

    public function state(Model $subject): array
    {
        /** @var Election $subject */
        return ['status' => $subject->status]
            + $subject->only(self::TEXTS)
            + ElectionSchedule::of($subject)
            + ['nomination_fee' => $subject->nomination_fee === null ? null : (string) $subject->nomination_fee]
            + ['posts' => $subject->positions()->with('position')->orderBy('id')->get()
                ->map(fn ($contest): array => ['id' => $contest->id, 'post' => $contest->position?->code, 'name_en' => $contest->position?->name_en, 'name_hi' => $contest->position?->name_hi,
                    'seats' => $contest->seats, 'max_selections' => $contest->max_selections, 'order' => $contest->sort_order, 'fee' => NominationFee::for($subject, $contest)])->all()];
    }

    public function validate(Model $subject, array $proposed): array
    {
        /** @var Election $subject */
        if ($subject->status !== ElectionStatus::Draft || ElectionService::publishBlockers($subject) !== []) {
            throw new AdminActionDenied('elections.errors.not_ready');
        }

        return ['status' => ElectionStatus::Published->value];
    }

    public function changes(array $before, array $proposed): array
    {
        $rows = [[
            'label' => __('admin.elections.status'),
            'old' => ElectionStatus::tryFrom((string) ($before['status'] ?? ''))?->label(),
            'new' => ElectionStatus::tryFrom((string) ($proposed['status'] ?? ''))?->label(),
        ]];
        foreach (['name_en', 'name_hi', 'description_en', 'description_hi', 'rules_en', 'rules_hi'] as $field) {
            $rows[] = ['label' => __('elections.fields.'.$field), 'old' => null, 'new' => $before[$field] ?? null];
        }
        foreach (array_keys(ElectionSchedule::FIELDS) as $field) {
            $rows[] = ['label' => __('elections.fields.'.$field), 'old' => null, 'new' => isset($before[$field]) ? DateTimeDisplay::format(CarbonImmutable::parse($before[$field])) : null];
        }
        foreach ((array) ($before['posts'] ?? []) as $post) {
            $rows[] = ['label' => (string) (app()->getLocale() === 'hi' ? ($post['name_hi'] ?? '') : ($post['name_en'] ?? '')), 'old' => null,
                'new' => __('elections.positions.summary', ['seats' => $post['seats'] ?? 0, 'selections' => $post['max_selections'] ?? 0])
                    .'; '.__('nominations.fees.title').': '.(isset($post['fee']) ? Money::format((string) $post['fee']) : __('nominations.fees.undecided'))];
        }

        return $rows;
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var Election $subject */
        $this->lifecycle->transition($subject, ElectionStatus::Published, $context->checker ?? $context->maker, $context->reason,
            $context->request === null ? [] : ['approval_request_id' => $context->request->getKey()], $context);

        AnnounceElection::dispatch($subject->getKey())->afterCommit();
    }
}
