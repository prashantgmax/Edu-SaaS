<?php

namespace Tests\Feature\Database;

use App\Enums\MembershipStatus;
use App\Models\AdminActivityLog;
use App\Models\BallotOption;
use App\Models\BallotRecord;
use App\Models\Candidate;
use App\Models\Member;
use App\Models\MembershipStatusHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * Audit logs, status histories and ballots cannot be changed through Eloquent.
 */
class AppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_rows_cannot_be_updated_or_deleted(): void
    {
        $log = (new AdminActivityLog)->forceFill([
            'action' => 'plans.update', 'module' => 'plans', 'reason' => 'test',
        ]);
        $log->save();

        $log->reason = 'tampered';
        $this->assertThrows(fn () => $log->save(), LogicException::class);
        $this->assertThrows(fn () => $log->delete(), LogicException::class);
        $this->assertSame('test', DB::table('admin_activity_logs')->value('reason'));
    }

    public function test_status_history_rows_cannot_be_updated_or_deleted(): void
    {
        $member = Member::factory()->create();
        $history = (new MembershipStatusHistory)->forceFill([
            'member_id' => $member->id, 'to_status' => MembershipStatus::Draft,
        ]);
        $history->save();

        $history->to_status = MembershipStatus::Approved;
        $this->assertThrows(fn () => $history->save(), LogicException::class);
        $this->assertThrows(fn () => $history->delete(), LogicException::class);
    }

    public function test_ballot_records_get_a_random_v4_id_and_are_immutable(): void
    {
        $candidate = Candidate::factory()->create();
        $optionId = DB::table('ballot_options')->insertGetId([
            'election_id' => $candidate->election_id, 'election_position_id' => $candidate->election_position_id,
            'candidate_id' => $candidate->id, 'display_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $option = BallotOption::query()->findOrFail($optionId);

        $ballot = (new BallotRecord)->forceFill([
            'election_id' => $option->election_id,
            'election_position_id' => $option->election_position_id,
            'ballot_option_id' => $option->id,
            'integrity_hash' => str_repeat('f', 64),
        ]);
        $ballot->save();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $ballot->id);

        $ballot->integrity_hash = str_repeat('e', 64);
        $this->assertThrows(fn () => $ballot->save(), LogicException::class);
        $this->assertThrows(fn () => $ballot->delete(), LogicException::class);
        $this->assertSame(1, BallotRecord::query()->count());
    }

    public function test_ballot_records_reject_non_v4_ids(): void
    {
        $this->assertThrows(
            fn () => (new BallotRecord)->forceFill(['id' => '018f3c4e-7b2a-7c3d-8e4f-123456789abc'])->save(),
            LogicException::class,
        );
    }

    public function test_ballot_records_are_not_mass_assignable(): void
    {
        $this->assertThrows(fn () => new BallotRecord(['ballot_option_id' => 1]));
    }
}
