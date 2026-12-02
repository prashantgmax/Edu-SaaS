<?php

namespace Tests\Unit\Voting;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SensitiveParameter;

/**
 * Technical separation of identity and vote (SRS §11.2) as a rule about the
 * source code itself: the two sides do not know each other, and only the cast
 * transaction knows both. Comments do not count, code does.
 */
class VotingArchitectureTest extends TestCase
{
    /** The only code that may touch ballots (roadmap: no screen, export or report lists them). */
    private const BALLOT_CODE = [
        'app/Models/BallotRecord.php',
        'app/Services/Voting/Ballot/AnonymousBallotStore.php',
        'app/Services/Voting/SecrecyCheck.php', // reads the structure, never a row
    ];

    /** The only code that may use the ballot store. */
    private const STORE_USERS = [
        'app/Services/Results/ResultService.php', // votes per candidate, after the seal (Phase 19)
        'app/Services/Voting/Ballot/AnonymousBallotStore.php',
        'app/Services/Voting/Ballot/BallotBoxSealService.php',
        'app/Services/Voting/BallotBoxCheck.php',
        'app/Services/Voting/BallotCastService.php',
    ];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * @return list<string> paths relative to the project
     */
    private static function files(string ...$directories): array
    {
        $files = [];
        foreach ($directories as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::root().'/'.$directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen(self::root()) + 1));
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * The code without comments. Blade files are used as they are.
     */
    private static function code(string $file): string
    {
        $source = (string) file_get_contents(self::root().'/'.$file);
        if (str_ends_with($file, '.blade.php')) {
            return $source;
        }

        $code = '';
        foreach (token_get_all($source) as $token) {
            if (! is_array($token)) {
                $code .= $token;
            } elseif (! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= $token[1];
            }
        }

        return $code;
    }

    public function test_the_expected_classes_exist(): void
    {
        $this->assertSame([
            'app/Services/Voting/Ballot/AnonymousBallotStore.php', 'app/Services/Voting/Ballot/BallotBoxLocked.php', 'app/Services/Voting/Ballot/BallotBoxSealService.php',
            'app/Services/Voting/Ballot/BallotIntegrity.php', 'app/Services/Voting/Ballot/BallotStoreFailed.php',
            'app/Services/Voting/BallotBoxCheck.php', 'app/Services/Voting/BallotCastService.php', 'app/Services/Voting/BallotConfirmation.php', 'app/Services/Voting/BallotPaper.php',
            'app/Services/Voting/Padding.php', 'app/Services/Voting/SecrecyCheck.php', 'app/Services/Voting/VoteReceipt.php',
            'app/Services/Voting/Voter/ConfirmationReference.php', 'app/Services/Voting/Voter/ParticipationLedger.php', 'app/Services/Voting/Voter/VoterEligibilityService.php',
            'app/Services/Voting/Voter/VotingSessionService.php',
            'app/Services/Voting/VotingDenied.php', 'app/Services/Voting/VotingFlow.php',
        ], self::files('app/Services/Voting'), 'A new voting class must be added to one side of these rules.');
    }

    public function test_the_ballot_side_does_not_know_voters(): void
    {
        $files = [...self::files('app/Services/Voting/Ballot', 'app/Support/Ballot'), 'app/Models/BallotRecord.php'];
        $this->assertGreaterThan(5, count($files));
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\b(Member|User|VotingSession|VotingSessionService|Voter\w*|ParticipationLedger|\w*Participation\w*|\w*Eligib\w*|ConfirmationReference|OtpVerification|Request|Auth|AuditLogger)\b|member_id|user_id|session_token|voted_at|confirmation_reference|voter_|voting_sessions|ip_address|user_agent/',
                self::code($file), $file);
        }
    }

    public function test_the_voter_side_does_not_know_ballots(): void
    {
        $files = [...self::files('app/Services/Voting/Voter'), 'app/Models/VoterParticipation.php', 'app/Models/VoterEligibility.php', 'app/Models/VotingSession.php', 'app/Models/VoterListVersion.php'];
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/ballot|candidate|option_?id|selection|choice/i', self::code($file), $file);
        }
    }

    public function test_only_the_ballot_store_touches_ballots(): void
    {
        $found = [];
        foreach (self::files('app', 'routes', 'resources/views', 'config', 'database/seeders', 'database/factories') as $file) {
            if (preg_match('/BallotRecord|ballot_records/', self::code($file)) === 1) {
                $found[] = $file;
            }
        }
        $this->assertSame(self::BALLOT_CODE, $found);
    }

    public function test_only_casting_sealing_and_checking_use_the_store(): void
    {
        $found = array_values(array_filter(self::files('app', 'routes', 'resources/views'), fn (string $file) => str_contains(self::code($file), 'AnonymousBallotStore')));
        $this->assertSame(self::STORE_USERS, $found);

        // Counting asks for numbers only.
        $this->assertSame(['tally'], array_values(array_unique(self::storeCalls('app/Services/Results/ResultService.php'))));

        // Ballots are stored in one place only.
        $putters = array_values(array_filter(self::STORE_USERS, fn (string $file) => preg_match('/->put\(/', self::code($file)) === 1));
        $this->assertSame(['app/Services/Voting/BallotCastService.php'], $putters);
    }

    /**
     * @return list<string> methods of the store a file calls
     */
    private static function storeCalls(string $file): array
    {
        preg_match_all('/\$this->store->(\w+)\(/', self::code($file), $calls);

        return $calls[1];
    }

    public function test_casting_is_never_logged_queued_cached_or_announced(): void
    {
        foreach (['app/Services/Voting/BallotCastService.php', 'app/Services/Voting/BallotPaper.php', 'app/Services/Voting/BallotConfirmation.php', 'app/Services/Voting/VotingDenied.php', ...self::files('app/Services/Voting/Ballot')] as $file) {
            $this->assertDoesNotMatchRegularExpression('/\b(Log|logger|report|info|AuditLogger|Event|event|dispatch\w*|ShouldQueue|Queue|Bus|Cache|cache|session\(|Session::|Notification|Mail|Broadcast\w*|Storage|file_put_contents|error_log|dump|dd)\b\s*(::|\(|;)/', self::code($file), $file);
            $this->assertStringNotContainsString('ShouldQueue', self::code($file), $file);
        }
        foreach (self::files('app/Jobs', 'app/Listeners', 'app/Events', 'app/Notifications', 'app/Mail', 'app/Exports') as $file) {
            $this->assertDoesNotMatchRegularExpression('/BallotPaper|BallotCast|AnonymousBallot|BallotRecord|BallotBox/', self::code($file), $file);
        }
    }

    public function test_every_parameter_that_carries_a_choice_or_a_token_is_marked(): void
    {
        $checked = 0;
        foreach (self::files('app/Services/Voting') as $file) {
            $class = new ReflectionClass('App\\'.str_replace(['app/', '/', '.php'], ['', '\\', ''], $file));
            foreach ($class->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }
                foreach ($method->getParameters() as $parameter) {
                    if (! preg_match('/^(optionId|paper|choices|token|sessionToken|reference|value|cause|confirmation|submissionKey|key|code)$/', $parameter->getName())) {
                        continue;
                    }
                    $this->assertNotEmpty($parameter->getAttributes(SensitiveParameter::class), "{$class->getName()}::{$method->getName()}(\${$parameter->getName()})");
                    $checked++;
                }
            }
        }
        $this->assertGreaterThanOrEqual(20, $checked);
    }

    public function test_ballots_are_read_without_any_order_of_time(): void
    {
        $code = self::code('app/Services/Voting/Ballot/AnonymousBallotStore.php');
        $this->assertDoesNotMatchRegularExpression('/latest\(\)|oldest|created_at|timestamp|rowid|information_schema|innodb/i', $code);
        $this->assertDoesNotMatchRegularExpression('/->(update|delete|forceDelete|truncate|upsert|increment)\(|\b(update|delete|truncate|replace)\s+(from|into|`|table)/i', $code, 'Nothing is changed or removed.');
    }
}
