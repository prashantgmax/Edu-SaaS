<?php

namespace App\Services\Elections;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\ElectionRule;
use App\Models\ElectionStatusHistory;
use App\Models\Position;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Support\Elections\ElectionLocks;
use App\Support\Elections\ElectionRules;
use App\Support\Elections\ElectionSchedule;
use App\Support\Elections\NominationFee;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Create and configure elections (SRS §8.1, §8.3). Publishing goes through
 * the two-person approval (PublishElectionAction). Authorization is the
 * policies' job; locks are checked here, under the election row lock.
 */
final class ElectionService
{
    private const DETAILS = ['name_en', 'name_hi', 'election_level_id', 'description_en', 'description_hi', 'rules_en', 'rules_hi'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated; schedule values are UTC instants
     */
    public function create(array $data, User $actor): Election
    {
        return DB::transaction(function () use ($data, $actor): Election {
            $election = (new Election)->forceFill($this->fields($data, self::DETAILS) + $this->fields($data, array_keys(ElectionSchedule::FIELDS)) + [
                'code' => $data['code'],
                'geographical_scope' => 'national', // C-02: fixed
                'currency' => (string) config('eams.currency', 'INR'),
                'status' => ElectionStatus::Draft,
                'created_by_user_id' => $actor->getKey(),
            ]);
            $election->save();

            (new ElectionStatusHistory)->forceFill([
                'election_id' => $election->getKey(), 'from_status' => null, 'to_status' => ElectionStatus::Draft,
                'changed_by_user_id' => $actor->getKey(), 'changed_at' => now(),
            ])->save();

            $this->record('election.created', $election, [], ['election_code' => $election->code] + $this->readable($election->only([...self::DETAILS, ...array_keys(ElectionSchedule::FIELDS)])), $actor);

            return $election;
        });
    }

    /**
     * @param  array<string, mixed>  $data  complete validated set
     *
     * @throws AdminActionDenied
     */
    public function update(Election $election, array $data, User $actor): Election
    {
        return DB::transaction(function () use ($election, $data, $actor): Election {
            $locked = $this->lock($election);
            $before = $this->readable($locked->only([...self::DETAILS, ...array_keys(ElectionSchedule::FIELDS)]));

            foreach ([ElectionLocks::DETAILS => self::DETAILS, ElectionLocks::SCHEDULE => array_keys(ElectionSchedule::FIELDS)] as $part => $fields) {
                $wanted = $this->fields($data, $fields);
                $changed = $this->readable($wanted) !== $this->readable($locked->only($fields));
                if ($changed && ElectionLocks::isLocked($locked, $part)) {
                    throw new AdminActionDenied('elections.errors.locked');
                }
                $locked->forceFill($wanted);
            }
            $locked->save();

            $this->recordChanges('election.updated', $locked, $before, $this->readable($locked->refresh()->only(array_keys($before))), $actor);

            return $locked;
        });
    }

    // ---- Posts and seats -------------------------------------------------------

    /**
     * @throws AdminActionDenied
     */
    public function addPosition(Election $election, Position $position, int $seats, int $maxSelections, int $sortOrder, User $actor): ElectionPosition
    {
        return DB::transaction(function () use ($election, $position, $seats, $maxSelections, $sortOrder, $actor): ElectionPosition {
            $locked = $this->open($election, ElectionLocks::POSITIONS);
            $this->assertSeats($seats, $maxSelections);

            if (! $position->is_active || $position->election_level_id !== $locked->election_level_id) {
                throw new AdminActionDenied('elections.errors.position_unavailable');
            }
            if ($locked->positions()->where('position_id', $position->getKey())->exists()) {
                throw new AdminActionDenied('elections.errors.position_taken');
            }

            $contest = (new ElectionPosition)->forceFill([
                'election_id' => $locked->getKey(), 'position_id' => $position->getKey(),
                'seats' => $seats, 'max_selections' => $maxSelections, 'sort_order' => $sortOrder,
            ]);
            $contest->save();

            $this->record('election.position_added', $locked, [], ['post' => $position->code] + $contest->only(['seats', 'max_selections', 'sort_order']), $actor);

            return $contest;
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function updatePosition(ElectionPosition $contest, int $seats, int $maxSelections, int $sortOrder, User $actor): void
    {
        DB::transaction(function () use ($contest, $seats, $maxSelections, $sortOrder, $actor): void {
            $locked = $this->open($contest->election()->firstOrFail(), ElectionLocks::POSITIONS);
            $this->assertSeats($seats, $maxSelections);

            $row = ElectionPosition::query()->with('position')->whereKey($contest->getKey())->lockForUpdate()->firstOrFail();
            $before = $row->only(['seats', 'max_selections', 'sort_order']);
            $row->forceFill(['seats' => $seats, 'max_selections' => $maxSelections, 'sort_order' => $sortOrder])->save();

            $this->recordChanges('election.position_updated', $locked, $before, $row->only(array_keys($before)), $actor, ['post' => $row->position?->code]);
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function removePosition(ElectionPosition $contest, User $actor): void
    {
        DB::transaction(function () use ($contest, $actor): void {
            $locked = $this->open($contest->election()->firstOrFail(), ElectionLocks::POSITIONS);
            $row = ElectionPosition::query()->with('position')->whereKey($contest->getKey())->lockForUpdate()->firstOrFail();

            if ($row->nominations()->exists() || $row->candidates()->exists()) {
                throw new AdminActionDenied('elections.errors.position_in_use');
            }

            $old = ['post' => $row->position?->code] + $row->only(['seats', 'max_selections']);
            ElectionRule::query()->where('election_position_id', $row->getKey())->delete();
            $row->delete();

            $this->record('election.position_removed', $locked, $old, [], $actor);
        });
    }

    // ---- Nomination fees -------------------------------------------------------

    /**
     * Fee of the election and (optional) of single posts (SRS §9.3). null =
     * not set; 0.00 = no fee.
     *
     * @param  array<int, ?string>  $postFees  election position id => fee
     *
     * @throws AdminActionDenied
     */
    public function setFees(Election $election, ?string $fee, array $postFees, User $actor): void
    {
        DB::transaction(function () use ($election, $fee, $postFees, $actor): void {
            $locked = $this->open($election, ElectionLocks::FEES);
            $contests = $locked->positions()->with('position')->get()->keyBy('id');
            $normalize = fn (?string $value): ?string => $value === null || trim($value) === '' ? null : Money::normalize($value);

            $values = fn (): array => ['election' => $locked->nomination_fee === null ? null : (string) $locked->nomination_fee]
                + $contests->mapWithKeys(fn (ElectionPosition $c): array => ['post '.$c->position?->code => $c->nomination_fee === null ? null : (string) $c->nomination_fee])->all();
            $before = $values();

            $locked->forceFill(['nomination_fee' => $normalize($fee)])->save();
            foreach ($postFees as $id => $postFee) {
                $contest = $contests->get($id) ?? throw new AdminActionDenied('elections.errors.position_unavailable');
                $contest->forceFill(['nomination_fee' => $normalize($postFee)])->save();
            }

            $this->recordChanges('election.fees_updated', $locked->refresh(), $before, $values(), $actor);
        });
    }

    // ---- Rules -----------------------------------------------------------------

    /**
     * Set or clear one rule (null = not decided).
     *
     * @throws AdminActionDenied
     */
    public function setRule(Election $election, string $key, mixed $value, ?ElectionPosition $contest, User $actor): void
    {
        $definition = ElectionRules::CATALOG[$key] ?? throw new \LogicException("Unknown election rule [{$key}].");
        if ($contest !== null && (! $definition['per_post'] || $contest->election_id !== $election->getKey())) {
            throw new \LogicException("Rule [{$key}] cannot be set for this post.");
        }

        DB::transaction(function () use ($election, $key, $value, $contest, $definition, $actor): void {
            $locked = $this->lock($election);
            $rule = ElectionRule::query()->where('election_id', $locked->getKey())->where('rule_key', $key)
                ->where('election_position_id', $contest?->getKey())->lockForUpdate()->first();

            $value = $value instanceof DateTimeInterface ? CarbonImmutable::instance($value)->utc()->toIso8601ZuluString() : $value;
            if ($rule?->value === $value) {
                return;
            }
            if (ElectionLocks::isLocked($locked, $definition['lock'])) {
                throw new AdminActionDenied('elections.errors.locked');
            }

            $old = $rule?->value;
            if ($value === null) {
                $rule?->delete();
            } else {
                ($rule ?? (new ElectionRule)->forceFill(['election_id' => $locked->getKey(), 'election_position_id' => $contest?->getKey(), 'rule_key' => $key]))
                    ->forceFill(['value' => $value, 'updated_by_user_id' => $actor->getKey()])->save();
            }

            $this->record($value === null ? 'election.rule_cleared' : 'election.rule_set', $locked,
                ['rule' => $key, 'value' => $old], ['rule' => $key, 'value' => $value, 'post_id' => $contest?->getKey()], $actor);
        });
    }

    // ---- Publishing --------------------------------------------------------------

    /**
     * What is missing before the election can be published.
     *
     * @return list<array{key: string, params: array<string, string>}>
     */
    public static function publishBlockers(Election $election): array
    {
        $blockers = [];
        $add = function (string $key, array $params = []) use (&$blockers): void {
            $blockers[] = ['key' => 'elections.blockers.'.$key, 'params' => $params];
        };

        foreach (['description', 'rules'] as $text) {
            foreach (['en', 'hi'] as $locale) {
                if (blank($election->getAttribute("{$text}_{$locale}"))) {
                    $add('missing', ['field' => "elections.fields.{$text}_{$locale}"]);
                }
            }
        }
        foreach (ElectionSchedule::missing($election) as $field) {
            $add('missing', ['field' => 'elections.fields.'.$field]);
        }
        foreach (array_keys(ElectionSchedule::problems(ElectionSchedule::of($election))) as $field) {
            $add('order', ['field' => 'elections.fields.'.$field]);
        }
        if ($election->nomination_starts_at !== null && ! $election->nomination_starts_at->isFuture()) {
            $add('nominations_in_past');
        }

        $contests = $election->positions()->with('position')->get();
        if ($contests->isEmpty()) {
            $add('no_positions');
        }
        foreach ($contests as $contest) {
            if (NominationFee::for($election, $contest) === null) {
                $add('fee_undecided', ['post' => (string) $contest->position?->localized('name')]);
            }
            if (! $contest->position?->is_active) {
                $add('position_inactive', ['post' => (string) $contest->position?->localized('name')]);
            }
            if (($contest->seats > 1 || $contest->max_selections > 1) && config('elections.multi_seat_confirmed') !== true) {
                $add('multi_seat', ['post' => (string) $contest->position?->localized('name')]);
            }
        }

        return $blockers;
    }

    private function assertSeats(int $seats, int $maxSelections): void
    {
        if ($seats < 1 || $seats > 255 || $maxSelections < 1 || $maxSelections > $seats) {
            throw new AdminActionDenied('elections.errors.seats');
        }
    }

    private function lock(Election $election): Election
    {
        return Election::query()->whereKey($election->getKey())->lockForUpdate()->firstOrFail();
    }

    private function open(Election $election, string $part): Election
    {
        $locked = $this->lock($election);
        if (ElectionLocks::isLocked($locked, $part)) {
            throw new AdminActionDenied('elections.errors.locked');
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function fields(array $data, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            $values[$field] = $value === '' ? null : $value;
        }

        return $values;
    }

    /**
     * Comparable and loggable: dates as UTC text.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function readable(array $values): array
    {
        return array_map(fn (mixed $value): mixed => $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)->utc()->toIso8601ZuluString()
            : ($value === null ? null : (string) $value), $values);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $context
     */
    private function recordChanges(string $action, Election $election, array $before, array $after, User $actor, array $context = []): void
    {
        $changed = array_flip(array_keys(array_filter($after, fn (mixed $value, string $field): bool => $value !== $before[$field], ARRAY_FILTER_USE_BOTH)));
        if ($changed !== []) {
            $this->record($action, $election, $context + array_intersect_key($before, $changed), $context + array_intersect_key($after, $changed), $actor);
        }
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function record(string $action, Election $election, array $old, array $new, User $actor): void
    {
        $this->audit->record('elections', $action, $election, old: $old, new: $new, electionId: $election->getKey(), actor: $actor);
    }
}
