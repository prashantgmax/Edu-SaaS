<?php

namespace Tests\Unit\Voting;

use App\Services\Voting\BallotPaper;
use App\Services\Voting\VotingDenied;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

/**
 * Choices live in memory only: never serialized, copied, dumped or logged.
 */
class BallotPaperTest extends TestCase
{
    public function test_holds_one_choice_per_contest(): void
    {
        $paper = new BallotPaper([12 => '900000027', '3' => 900000017]);
        $this->assertSame([3, 12], $paper->contests());
        $this->assertSame([900000017, 900000027], [$paper->optionFor(3), $paper->optionFor(12)]);
    }

    public function test_refuses_everything_else(): void
    {
        foreach ([
            [[], 'voting.errors.nothing_chosen'],
            [[3 => [1, 2]], null], [[3 => null], null], [[3 => ''], null], [[3 => '1,2'], null], [[3 => 1.5], null], [[3 => true], null], [[3 => new \stdClass], null],
            [[3 => 0], null], [[3 => -1], null], [[3 => '1e3'], null], [[3 => '0x1A'], null], [[3 => '01'], null], [[3 => '99999999999999999999'], null],
            [['x' => 1], null], [['' => 1], null], [[0 => 1], null], [['-1' => 1], null], [['03' => 1], null],
        ] as [$choices, $key]) {
            try {
                new BallotPaper($choices);
                $this->fail((string) json_encode($choices));
            } catch (VotingDenied $denied) {
                $this->assertSame($key ?? 'voting.errors.invalid_choice', $denied->messageKey);
                $this->assertStringNotContainsString('99999', $denied->getMessage());
            }
        }
    }

    public function test_two_spellings_of_one_contest_are_refused(): void
    {
        $this->expectException(VotingDenied::class);
        new BallotPaper([3 => 900000017, ' 3' => 900000027]);
    }

    public function test_shows_nothing_in_any_form(): void
    {
        $paper = new BallotPaper([3 => 900000017]);
        ob_start();
        var_dump($paper);
        $dumped = (string) ob_get_clean();

        foreach ([
            $dumped, print_r($paper, true), var_export($paper, true), (string) json_encode($paper), (string) json_encode(['paper' => $paper]),
            (string) print_r((array) $paper, true), (string) (new CliDumper)->dump((new VarCloner)->cloneVar($paper), true),
            (string) (new CliDumper)->dump((new VarCloner)->cloneVar(fn () => $paper), true),
        ] as $output) {
            $this->assertStringNotContainsString('900000017', $output);
        }
    }

    public function test_cannot_be_serialized_or_copied(): void
    {
        $paper = new BallotPaper([3 => 900000017]);
        foreach ([fn () => serialize($paper), fn () => serialize(['job' => $paper]), fn () => clone $paper, fn () => unserialize('O:'.strlen(BallotPaper::class).':"'.BallotPaper::class.'":1:{s:1:"x";i:1;}')] as $attempt) {
            try {
                $attempt();
                $this->fail('Choices left memory.');
            } catch (LogicException $e) {
                $this->assertStringStartsWith('Ballot choices are never', $e->getMessage());
            }
        }
    }
}
