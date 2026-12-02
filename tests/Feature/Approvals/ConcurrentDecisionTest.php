<?php

namespace Tests\Feature\Approvals;

use App\Models\AdminActivityLog;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Services\Approvals\ApprovalActions;
use App\Services\Approvals\ApprovalService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesAdmins;
use Tests\Support\RenameElectionAction;
use Tests\TestCase;

/**
 * Several people deciding at the same moment — real parallel PHP processes
 * and real InnoDB locks: one decision, one execution.
 */
class ConcurrentDecisionTest extends TestCase
{
    use CreatesAdmins, DatabaseMigrations;

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $calls  command, id, user id
     * @return list<string>
     */
    private function inParallel(array $calls): array
    {
        $startAt = microtime(true) + 6; // every process has booted by then
        $connection = config('database.default');

        $processes = array_map(function (array $call) use ($startAt, $connection): Process {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/decide_approval.php'), $call[0], (string) $call[1], (string) $call[2], sprintf('%.4F', $startAt)],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_DATABASE' => (string) config("database.connections.{$connection}.database"), 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array'],
            );
            $process->setTimeout(120);
            $process->start();

            return $process;
        }, $calls);

        return array_map(function (Process $process): string {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

            return trim($process->getOutput());
        }, $processes);
    }

    public function test_one_decision_and_one_execution(): void
    {
        $this->seedRbac();
        app(ApprovalActions::class)->register(new RenameElectionAction);
        $maker = $this->superAdmin();
        $checkers = array_map(fn () => $this->superAdmin(), range(1, 4));
        $election = Election::factory()->create(['name_en' => 'Old name']);

        // Four administrators ask for the same thing at once → one request.
        $outcomes = $this->inParallel(array_map(fn ($user) => ['submit', $election->id, $user->id], $checkers));
        sort($outcomes);
        $this->assertSame(['DENIED approvals.errors.already_pending', 'DENIED approvals.errors.already_pending', 'DENIED approvals.errors.already_pending', 'OK 0'], $outcomes);
        $pending = ApprovalRequest::query()->sole();
        app(ApprovalService::class)->reject($pending, $maker, 'Start over');

        // Two approvals and two rejections of one request → exactly one counts.
        $request = app(ApprovalService::class)->submit('voter_list_freeze', $election->fresh(), ['name_en' => 'New name'], 'Test', $maker);
        $outcomes = $this->inParallel([
            ['approve', $request->id, $checkers[0]->id], ['approve', $request->id, $checkers[1]->id],
            ['reject', $request->id, $checkers[2]->id], ['reject', $request->id, $checkers[3]->id],
        ]);
        $this->assertCount(1, array_filter($outcomes, fn (string $o) => str_starts_with($o, 'OK')), implode(' | ', $outcomes));
        $this->assertCount(3, array_filter($outcomes, fn (string $o) => $o === 'DENIED approvals.errors.not_pending'), implode(' | ', $outcomes));

        $request->refresh();
        $executed = $request->status === ApprovalRequest::STATUS_EXECUTED;
        $this->assertContains($request->status, [ApprovalRequest::STATUS_EXECUTED, ApprovalRequest::STATUS_REJECTED]);
        $this->assertSame($executed ? 'New name' : 'Old name', $election->fresh()->name_en);
        $this->assertSame($executed ? 1 : 0, AdminActivityLog::query()->where('action', 'approval.executed')->count());

        // Four approvals of one request → executed once.
        $again = app(ApprovalService::class)->submit('voter_list_freeze', $election->fresh(), ['name_en' => 'Final name'], 'Test', $maker);
        $outcomes = $this->inParallel(array_map(fn ($user) => ['approve', $again->id, $user->id], $checkers));
        $this->assertSame(1, array_count_values($outcomes)['OK 1'] ?? 0, implode(' | ', $outcomes));
        $this->assertSame('Final name', $election->fresh()->name_en);
        $this->assertSame(1, AdminActivityLog::query()->where('action', 'approval.executed')->where('subject_id', $again->id)->count());
    }
}
