<?php

namespace Tests\Unit\Voting;

use App\Models\VotingSession;
use App\Services\Voting\BallotConfirmation;
use App\Services\Voting\BallotPaper;
use App\Services\Voting\Padding;
use App\Services\Voting\VotingDenied;
use Tests\TestCase;

/**
 * Proof of the confirmation screen: for these choices, in this session, and
 * unreadable without the application key.
 */
class BallotConfirmationTest extends TestCase
{
    private function votingSession(int $id = 7, int $election = 3): VotingSession
    {
        return (new VotingSession)->forceFill(['id' => $id, 'election_id' => $election]);
    }

    private function assertRefused(string $confirmation, VotingSession $session, BallotPaper $paper): void
    {
        try {
            BallotConfirmation::open($confirmation, $session, $paper);
            $this->fail($confirmation);
        } catch (VotingDenied $denied) {
            $this->assertSame('voting.errors.not_confirmed', $denied->messageKey);
        }
    }

    public function test_is_valid_for_the_same_choices_in_the_same_session_only(): void
    {
        $confirmation = BallotConfirmation::issue($this->votingSession(), new BallotPaper([5 => 900000017, 6 => 900000027]));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}\.[0-9a-f]{64}$/', $confirmation);

        // The order of the contests does not matter.
        $this->assertSame(substr($confirmation, 0, 64), BallotConfirmation::open($confirmation, $this->votingSession(), new BallotPaper([6 => '900000027', 5 => '900000017'])));

        foreach ([[5 => 900000017], [5 => 900000027, 6 => 900000017], [5 => 900000017, 6 => 900000027, 7 => 1], [5 => 900000017, 6 => 900000028]] as $other) {
            $this->assertRefused($confirmation, $this->votingSession(), new BallotPaper($other));
        }
        $this->assertRefused($confirmation, $this->votingSession(id: 8), new BallotPaper([5 => 900000017, 6 => 900000027]));
        $this->assertRefused($confirmation, $this->votingSession(election: 4), new BallotPaper([5 => 900000017, 6 => 900000027]));
        config(['app.key' => 'another key']);
        $this->assertRefused($confirmation, $this->votingSession(), new BallotPaper([5 => 900000017, 6 => 900000027]));
    }

    public function test_refuses_malformed_proofs(): void
    {
        $paper = new BallotPaper([5 => 900000017]);
        $confirmation = BallotConfirmation::issue($this->votingSession(), $paper);
        [$key, $signature] = explode('.', $confirmation);
        foreach (['', '.', $key, $key.'.', '.'.$signature, $signature.'.'.$key, strtoupper($confirmation), $confirmation."\n", $confirmation.'.x', ' '.$confirmation, $key."\n.".$signature] as $wrong) {
            $this->assertRefused($wrong, $this->votingSession(), $paper);
        }
    }

    public function test_is_random_and_says_nothing_about_the_choice(): void
    {
        $proofs = array_map(fn () => BallotConfirmation::issue($this->votingSession(), new BallotPaper([5 => 900000017])), range(1, 50));
        $this->assertCount(50, array_unique($proofs));
        $this->assertCount(50, array_unique(array_map(fn (string $p) => substr($p, 65), $proofs)), 'Not even equal choices look equal.');
        foreach ($proofs as $proof) {
            $this->assertStringNotContainsString('900000017', $proof);
        }
    }

    public function test_padding_has_a_random_length(): void
    {
        $lengths = array_map(fn () => strlen(Padding::random()), range(1, 100));
        $this->assertGreaterThan(50, count(array_unique($lengths)));
        $this->assertGreaterThanOrEqual(32, min($lengths));
        $this->assertLessThanOrEqual(1024, max($lengths));
    }
}
