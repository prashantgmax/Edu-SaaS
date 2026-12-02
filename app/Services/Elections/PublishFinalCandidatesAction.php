<?php

namespace App\Services\Elections;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Models\BallotOption;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\Nomination;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovableAction;
use App\Services\Approvals\ApprovalContext;
use App\Services\Audit\AuditLogger;
use App\Services\Nominations\NominationReviewService;
use App\Support\Elections\CandidateList;
use App\Support\Elections\ElectionRules;
use Illuminate\Database\Eloquent\Model;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * Publish the final candidate list (SRS §8.1, §9.2 step 7; two-person
 * approval) and create the ballot options from it.
 *
 * Ballot order (BD-18): alphabetical and manual orders are part of what the
 * second person approves. A random order is drawn (CSPRNG) only when the
 * approved action runs, so neither person can influence or repeat it.
 *
 * Posts without or with too few candidates are shown, not decided (BD-17).
 */
final class PublishFinalCandidatesAction implements ApprovableAction
{
    public const KEY = 'candidates_final_publish';

    public const RANDOM = 'random';

    public const MANUAL = 'manual';

    public function __construct(private readonly ElectionLifecycle $lifecycle, private readonly AuditLogger $audit) {}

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

    /**
     * Why the final list cannot be published now (translation keys).
     *
     * @return list<string>
     */
    public static function blockers(Election $election): array
    {
        $blockers = [];
        $now = now();

        if ($election->status !== ElectionStatus::WithdrawalPeriod) {
            $blockers[] = $election->status->reached(ElectionStatus::WithdrawalPeriod) ? 'candidates.blockers.already_published' : 'candidates.blockers.scrutiny_not_completed';
        }
        if ($election->withdrawal_ends_at === null || $now < $election->withdrawal_ends_at) {
            $blockers[] = 'candidates.blockers.withdrawal_open';
        }
        if ($election->final_candidates_at === null || $now < $election->final_candidates_at) {
            $blockers[] = 'candidates.blockers.before_final_date';
        }
        if ($election->voting_starts_at === null
            || ($now >= $election->voting_starts_at && config('elections.final_list.allow_after_voting_start') !== true)) {
            $blockers[] = 'candidates.blockers.voting_started';
        }
        if (Nomination::query()->where('election_id', $election->getKey())->whereIn('status', NominationReviewService::OPEN)->exists()) {
            $blockers[] = 'candidates.blockers.open_nominations';
        }
        if (BallotOption::query()->where('election_id', $election->getKey())->exists()) {
            $blockers[] = 'candidates.blockers.already_published';
        }

        return array_values(array_unique($blockers));
    }

    public function state(Model $subject): array
    {
        /** @var Election $subject */
        return [
            'status' => $subject->status,
            'withdrawal_ends_at' => $subject->withdrawal_ends_at,
            'final_candidates_at' => $subject->final_candidates_at,
            'voting_starts_at' => $subject->voting_starts_at,
            'ballot_order' => ElectionRules::value($subject, ElectionRules::BALLOT_ORDER),
            'posts' => CandidateList::contests($subject)->map(fn (array $row): array => [
                'id' => $row['contest']->id, 'post' => $row['contest']->position?->code, 'name_en' => $row['contest']->position?->name_en, 'name_hi' => $row['contest']->position?->name_hi,
                'seats' => $row['contest']->seats, 'uncontested' => $row['uncontested'],
                'candidates' => $row['candidates']->sortBy('id')->map(fn (Candidate $c): array => [
                    'id' => $c->id, 'name' => $c->nomination?->snapshot_member_name, 'membership_id' => $c->nomination?->snapshot_membership_id,
                    'nomination' => $c->nomination?->nomination_id, 'membership' => $c->member?->status,
                ])->values()->all(),
            ])->all(),
            // Every nomination, so nothing can slip in or out unnoticed.
            'nominations' => Nomination::query()->where('election_id', $subject->getKey())->orderBy('id')->get(['id', 'status'])
                ->map(fn (Nomination $n): array => ['id' => $n->id, 'status' => $n->status])->all(),
        ];
    }

    public function validate(Model $subject, array $proposed): array
    {
        /** @var Election $subject */
        $blockers = self::blockers($subject);
        if ($blockers !== []) {
            throw new AdminActionDenied($blockers[0]);
        }

        $rule = (string) ElectionRules::value($subject, ElectionRules::BALLOT_ORDER);

        return [
            'status' => ElectionStatus::FinalCandidatesPublished->value,
            'ballot_order' => $rule,
            'order' => match ($rule) {
                self::RANDOM => null,
                self::MANUAL => $this->manualOrder($subject, $proposed['order'] ?? null),
                default => CandidateList::contests($subject)->map(fn (array $row): array => ['post' => $row['contest']->id, 'candidates' => $row['candidates']->pluck('id')->all()])->all(),
            },
        ];
    }

    public function changes(array $before, array $proposed): array
    {
        $rows = [[
            'label' => __('admin.elections.status'),
            'old' => ElectionStatus::tryFrom((string) ($before['status'] ?? ''))?->label(),
            'new' => ElectionStatus::tryFrom((string) ($proposed['status'] ?? ''))?->label(),
        ], [
            'label' => __('elections.rules.ballot_order'), 'old' => null,
            'new' => __('elections.rules.ballot_orders.'.($proposed['ballot_order'] ?? 'alphabetical')),
        ]];

        $orders = collect((array) ($proposed['order'] ?? []))->pluck('candidates', 'post');
        foreach ((array) ($before['posts'] ?? []) as $post) {
            $candidates = collect((array) ($post['candidates'] ?? []))->keyBy('id');
            $order = $orders->get($post['id']);
            $lines = collect($order ?? $candidates->keys()->all())->map(function ($id, int $i) use ($candidates, $order): string {
                $c = (array) $candidates->get($id, []);
                $line = ($order === null ? '• ' : ($i + 1).'. ').($c['name'] ?? '—').' ('.($c['membership_id'] ?? '—').', '.($c['nomination'] ?? '—').')';
                $status = MembershipStatus::tryFrom((string) ($c['membership'] ?? ''));

                return $status === MembershipStatus::Approved ? $line : $line.' — '.__('candidates.flags.membership', ['status' => (string) $status?->label()]);
            });
            if ($candidates->isEmpty()) {
                $lines->push(__('candidates.flags.empty'));
            } elseif ($post['uncontested'] ?? false) {
                $lines->push(__('candidates.flags.uncontested'));
            }
            if ($order === null && $candidates->isNotEmpty()) {
                $lines->push(__('candidates.random_note'));
            }

            $rows[] = ['label' => (string) (app()->getLocale() === 'hi' ? ($post['name_hi'] ?? '') : ($post['name_en'] ?? '')), 'old' => null, 'new' => $lines->implode("\n")];
        }

        return $rows;
    }

    public function execute(Model $subject, array $proposed, ApprovalContext $context): void
    {
        /** @var Election $subject */
        $candidates = Candidate::query()->where('election_id', $subject->getKey())->where('status', Candidate::STATUS_APPROVED)->lockForUpdate()->get()->groupBy('election_position_id');
        $order = ($proposed['order'] ?? null) === null
            ? $candidates->map(fn ($own): array => (new Randomizer(new Secure))->shuffleArray($own->pluck('id')->all()))
            : collect($proposed['order'])->pluck('candidates', 'post');

        $published = [];
        foreach ($subject->positions()->with('position')->get() as $contest) {
            $ids = array_map('intval', (array) $order->get($contest->getKey(), []));
            $expected = $candidates->get($contest->getKey())?->pluck('id')->sort()->values()->all() ?? [];
            if (collect($ids)->sort()->values()->all() !== $expected) {
                throw new AdminActionDenied('candidates.errors.order_incomplete');
            }

            foreach ($ids as $i => $id) {
                (new BallotOption)->forceFill(['election_id' => $subject->getKey(), 'election_position_id' => $contest->getKey(), 'candidate_id' => $id, 'display_order' => $i + 1])->save();
            }
            $published[(string) ($contest->position?->code ?? $contest->getKey())] = $ids;
        }

        Candidate::query()->where('election_id', $subject->getKey())->where('status', Candidate::STATUS_APPROVED)->update(['published_at' => now(), 'updated_at' => now()]);

        $this->lifecycle->transition($subject, ElectionStatus::FinalCandidatesPublished, $context->checker ?? $context->maker, $context->reason,
            $context->request === null ? [] : ['approval_request_id' => $context->request->getKey()], $context);

        $this->audit->record('candidates', 'candidates.final_published', $subject,
            new: ['order_rule' => $proposed['ballot_order'] ?? null, 'candidate_ids_by_post' => $published],
            reason: $context->reason, electionId: $subject->getKey(), actor: $context->checker ?? $context->maker);
    }

    /**
     * Every candidate of every post exactly once.
     *
     * @return list<array{post: int, candidates: list<int>}>
     */
    private function manualOrder(Election $election, mixed $proposed): array
    {
        $given = [];
        foreach (is_array($proposed) ? $proposed : [] as $row) {
            if (is_array($row) && isset($row['post'], $row['candidates']) && is_array($row['candidates'])) {
                $given[(int) $row['post']] = array_map('intval', array_values($row['candidates']));
            }
        }

        $order = [];
        foreach (CandidateList::contests($election) as $row) {
            $id = $row['contest']->id;
            $ids = $given[$id] ?? [];
            unset($given[$id]);
            $sorted = $ids;
            sort($sorted);
            if ($sorted !== $row['candidates']->pluck('id')->sort()->values()->all()) {
                throw new AdminActionDenied('candidates.errors.order_incomplete');
            }
            $order[] = ['post' => $id, 'candidates' => $ids];
        }
        if ($given !== []) {
            throw new AdminActionDenied('candidates.errors.order_incomplete');
        }

        return $order;
    }
}
