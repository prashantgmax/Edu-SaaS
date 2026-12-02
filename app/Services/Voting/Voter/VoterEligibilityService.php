<?php

namespace App\Services\Voting\Voter;

use App\Models\Election;
use App\Models\Member;
use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use Illuminate\Database\Eloquent\Builder;

/**
 * VOTER SIDE. May this member vote? Only the frozen voter list answers that
 * (SRS §10, §11.1 step 2); what happened to the membership afterwards is
 * BD-63 and not decided here.
 */
final class VoterEligibilityService
{
    public function entry(Election $election, Member $member): ?VoterEligibility
    {
        $list = $this->frozenList($election)->value('id');

        return $list === null ? null : $this->query((int) $list, $member)->first();
    }

    /**
     * Locked until the transaction ends: one member's steps in an election are
     * made one after the other. Reads nothing before it has the lock, so that
     * everything read afterwards is current.
     */
    public function lockEntry(Election $election, Member $member): ?VoterEligibility
    {
        $list = $this->frozenList($election)->sharedLock()->value('id');

        return $list === null ? null : $this->query((int) $list, $member)->lockForUpdate()->first();
    }

    /**
     * @return Builder<VoterListVersion>
     */
    private function frozenList(Election $election): Builder
    {
        return VoterListVersion::query()->where('election_id', $election->getKey())->where('status', VoterListVersion::STATUS_FROZEN);
    }

    /**
     * @return Builder<VoterEligibility>
     */
    private function query(int $listId, Member $member): Builder
    {
        return VoterEligibility::query()->where('voter_list_version_id', $listId)->where('member_id', $member->getKey())->where('is_eligible', true);
    }
}
