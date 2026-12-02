<?php

namespace Tests\Feature\Membership;

use App\Enums\MembershipStatus;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MemberMembership;
use App\Models\MembershipPlan;
use App\Models\MembershipStatusHistory;
use App\Models\User;
use App\Services\Membership\RegistrationPayment;
use App\Services\Membership\VerificationService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesAdmins;
use Tests\TestCase;

/**
 * Roadmap Phase 8 "Membership ID unique under concurrent approvals" — real
 * parallel PHP processes and real InnoDB locks (T-08). Needs committed data,
 * so it migrates instead of wrapping the test in a transaction.
 */
class ConcurrentApprovalTest extends TestCase
{
    use CreatesAdmins, DatabaseMigrations;

    private function pendingMember(MembershipPlan $plan): Member
    {
        $member = Member::factory()->create();
        $member->forceFill([
            'status' => MembershipStatus::PendingVerification,
            'membership_plan_id' => $plan->id,
            'registration_reference' => 'REG-CONC'.str_pad((string) $member->id, 6, '0', STR_PAD_LEFT),
            'submitted_at' => now(),
        ])->save();

        (new MembershipStatusHistory)->forceFill([
            'member_id' => $member->id, 'from_status' => MembershipStatus::Draft, 'to_status' => MembershipStatus::Submitted,
            'changed_at' => now(), 'metadata' => ['payment' => RegistrationPayment::NOT_REQUIRED],
        ])->save();

        foreach ([MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF] as $type) {
            (new MemberDocument)->forceFill([
                'member_id' => $member->id, 'document_type' => $type, 'file_upload_id' => FileUpload::factory()->create()->id,
                'review_status' => VerificationService::REVIEW_VERIFIED, 'is_current' => true,
            ])->save();
        }

        return $member;
    }

    /**
     * @param  list<int>  $memberIds
     * @return list<string>
     */
    private function approveInParallel(array $memberIds, User $admin): array
    {
        $startAt = microtime(true) + 6; // every process has booted by then
        $connection = config('database.default');

        $processes = array_map(function (int $memberId) use ($admin, $startAt, $connection): Process {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/approve_member.php'), (string) $memberId, (string) $admin->id, sprintf('%.4F', $startAt)],
                base_path(),
                ['APP_ENV' => 'testing', 'DB_DATABASE' => (string) config("database.connections.{$connection}.database"), 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array'],
            );
            $process->setTimeout(120);
            $process->start();

            return $process;
        }, $memberIds);

        return array_map(function (Process $process): string {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

            return trim($process->getOutput());
        }, $processes);
    }

    public function test_concurrent_approvals_never_share_a_membership_id_or_approve_twice(): void
    {
        $this->seedRbac();
        $admin = $this->superAdmin();
        $plan = MembershipPlan::factory()->free()->create();

        // Six different applications at the same moment → six different IDs.
        $members = array_map(fn () => $this->pendingMember($plan)->id, range(1, 6));
        $results = $this->approveInParallel($members, $admin);

        foreach ($results as $result) {
            $this->assertStringStartsWith('OK MEM-', $result);
        }
        $ids = Member::query()->whereKey($members)->pluck('membership_id')->sort()->values()->all();
        $this->assertSame(['MEM-000001', 'MEM-000002', 'MEM-000003', 'MEM-000004', 'MEM-000005', 'MEM-000006'], $ids);

        // Four administrators deciding the SAME application → exactly one wins.
        $same = $this->pendingMember($plan)->id;
        $outcomes = array_count_values(array_map(fn (string $r) => explode(' ', $r)[0], $this->approveInParallel([$same, $same, $same, $same], $admin)));
        $this->assertSame(1, $outcomes['OK']);
        $this->assertSame(3, $outcomes['DENIED']);
        $this->assertSame(1, MemberMembership::query()->where('member_id', $same)->count());
        $this->assertSame(1, MembershipStatusHistory::query()->where('member_id', $same)->where('to_status', MembershipStatus::Approved)->count());
    }
}
