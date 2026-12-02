<?php

namespace App\Services\Voting;

use App\Support\Hmac;
use JsonSerializable;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The choices of one submission: contest id => ballot option id. Lives only
 * in the memory of the casting request: it cannot be serialized (session,
 * cache, queue) or copied, and shows nothing when dumped or logged.
 */
final class BallotPaper implements JsonSerializable
{
    /** PHP never shows the inside of this wrapper in a dump, cast or trace. */
    private readonly SensitiveParameterValue $choices;

    /**
     * @param  array<int|string, mixed>  $choices
     *
     * @throws VotingDenied
     */
    public function __construct(#[SensitiveParameter] array $choices)
    {
        $clean = [];
        foreach ($choices as $contest => $option) {
            // Exactly one choice per contest (C-10: single selection).
            $contestId = self::id($contest);
            $optionId = self::id($option);
            if ($contestId === null || $optionId === null || isset($clean[$contestId])) {
                throw new VotingDenied('voting.errors.invalid_choice');
            }
            $clean[$contestId] = $optionId;
        }
        if ($clean === []) {
            throw new VotingDenied('voting.errors.nothing_chosen');
        }

        ksort($clean);
        $this->choices = new SensitiveParameterValue($clean);
    }

    /**
     * @return list<int>
     */
    public function contests(): array
    {
        return array_keys($this->choices->getValue());
    }

    public function optionFor(int $contestId): int
    {
        return $this->choices->getValue()[$contestId];
    }

    /**
     * Keyed hash over the choices and their context; says nothing without the key.
     */
    public function signature(string $context): string
    {
        return Hmac::hash('ballot-confirmation', $context.'|'.json_encode($this->choices->getValue(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, int>
     */
    public function __debugInfo(): array
    {
        return ['contests' => count($this->contests())];
    }

    /**
     * @return array<string, int>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('Ballot choices are never serialized.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Ballot choices are never serialized.');
    }

    public function __clone()
    {
        throw new LogicException('Ballot choices are never copied.');
    }

    private static function id(#[SensitiveParameter] mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }
}
