<?php

namespace App\Support\Elections;

use App\Models\Election;
use App\Models\ElectionRule;

/**
 * The per-election rules an administrator can set (election_rules, SRS §8.3).
 * Only points the SRS or a recorded decision mentions; nothing is invented. An
 * unset rule means "not decided": `default` is the recorded interim answer, or
 * null where a value must be decided before the rule can be used.
 */
final class ElectionRules
{
    public const CANDIDATE_ELIGIBILITY = 'candidate_eligibility';

    public const ALLOW_MULTIPLE_POSTS = 'allow_multiple_posts';

    public const BALLOT_ORDER = 'ballot_order';

    public const ABSTAIN_ALLOWED = 'abstain_allowed';

    public const VOTER_MIN_MEMBERSHIP_MONTHS = 'voter_min_membership_months';

    public const VOTER_CUTOFF_AT = 'voter_cutoff_at';

    public const VOTER_VALIDITY_REQUIRED = 'voter_validity_required';

    public const VOTER_FEE_CHECK = 'voter_fee_check';

    public const CANDIDATES_MAY_VOTE = 'candidates_may_vote';

    public const TIE_BREAKING = 'tie_breaking';

    /**
     * key => type, lock part, interim default, per post too?
     */
    public const CATALOG = [
        // BD-13: text only. Enforced is "Approved member" (Phase 14).
        self::CANDIDATE_ELIGIBILITY => ['type' => 'text', 'lock' => ElectionLocks::CANDIDATE_RULES, 'default' => null, 'per_post' => true],
        self::ALLOW_MULTIPLE_POSTS => ['type' => 'bool', 'lock' => ElectionLocks::CANDIDATE_RULES, 'default' => false, 'per_post' => false],          // BD-14
        self::BALLOT_ORDER => ['type' => 'choice', 'lock' => ElectionLocks::BALLOT_RULES, 'default' => 'alphabetical', 'per_post' => false],           // BD-18
        self::ABSTAIN_ALLOWED => ['type' => 'bool', 'lock' => ElectionLocks::BALLOT_RULES, 'default' => false, 'per_post' => false],                   // BD-22
        self::VOTER_MIN_MEMBERSHIP_MONTHS => ['type' => 'int', 'lock' => ElectionLocks::VOTER_RULES, 'default' => null, 'per_post' => false],          // BD-19
        self::VOTER_CUTOFF_AT => ['type' => 'datetime', 'lock' => ElectionLocks::VOTER_RULES, 'default' => null, 'per_post' => false],                 // BD-19
        self::VOTER_VALIDITY_REQUIRED => ['type' => 'bool', 'lock' => ElectionLocks::VOTER_RULES, 'default' => null, 'per_post' => false],             // BD-58
        self::VOTER_FEE_CHECK => ['type' => 'choice', 'lock' => ElectionLocks::VOTER_RULES, 'default' => null, 'per_post' => false],                   // C-19
        self::CANDIDATES_MAY_VOTE => ['type' => 'bool', 'lock' => ElectionLocks::VOTER_RULES, 'default' => true, 'per_post' => false],                 // BD-20
        // BD-26: the adopted rule in words. Not applied automatically.
        self::TIE_BREAKING => ['type' => 'text', 'lock' => ElectionLocks::TIE_BREAKING, 'default' => null, 'per_post' => false],
    ];

    public const BALLOT_ORDERS = ['alphabetical', 'random', 'manual'];

    /** C-19: the fee of the membership period on the cut-off date. */
    public const FEE_CURRENT_PERIOD = 'current_period';

    /** C-19: the fee of the first membership period. */
    public const FEE_REGISTRATION = 'registration_fee';

    /** Values of the "choice" rules. */
    public const OPTIONS = [
        self::BALLOT_ORDER => self::BALLOT_ORDERS,
        self::VOTER_FEE_CHECK => [self::FEE_CURRENT_PERIOD, self::FEE_REGISTRATION],
    ];

    public static function optionLabel(string $key, string $value): string
    {
        return __('elections.rules.'.($key === self::BALLOT_ORDER ? 'ballot_orders' : 'fee_checks').'.'.$value);
    }

    /**
     * The decided value, or the interim default.
     */
    public static function value(Election $election, string $key, ?int $electionPositionId = null): mixed
    {
        $rule = ElectionRule::query()->where('election_id', $election->getKey())->where('rule_key', $key)
            ->where('election_position_id', $electionPositionId)->first();

        return $rule === null ? self::CATALOG[$key]['default'] : $rule->value;
    }

    public static function isDecided(Election $election, string $key): bool
    {
        return ElectionRule::query()->where('election_id', $election->getKey())->where('rule_key', $key)->whereNull('election_position_id')->exists();
    }
}
