<?php

namespace Tests\Concerns;

use App\Enums\NominationStatus;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use App\Models\NominationDocument;
use App\Models\User;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\PublishFinalCandidatesAction;
use App\Services\Files\PrivateFileStore;
use App\Services\Nominations\NominationReviewService;
use Illuminate\Http\UploadedFile;

/**
 * Nominations and candidates for tests. Use with BuildsElections and
 * CreatesAdmins.
 */
trait BuildsNominations
{
    protected function nominationFor(ElectionPosition $contest, array $attributes = [], ?Member $member = null): Nomination
    {
        $member ??= Member::factory()->approved()->create();

        return Nomination::factory()->create($attributes + [
            'election_position_id' => $contest->id, 'member_id' => $member->id, 'fee_amount' => '0.00',
            'snapshot_member_name' => $member->full_name, 'snapshot_membership_id' => $member->membership_id,
            'snapshot_mobile' => '+919000012345', 'snapshot_email' => 'private@example.test', 'snapshot_address' => 'Private address 7',
            'snapshot_institution_name' => 'Test School', 'snapshot_designation' => 'Lecturer', 'candidate_introduction' => 'About the candidate',
        ])->fresh();
    }

    protected function documentFor(Nomination $nomination, string $name = 'certificate.pdf'): NominationDocument
    {
        $upload = app(PrivateFileStore::class)->store(UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"), 'nomination_document', null, ['application/pdf'], []);
        $document = (new NominationDocument)->forceFill(['nomination_id' => $nomination->id, 'file_upload_id' => $upload->id, 'sort_order' => 1]);
        $document->save();

        return $document;
    }

    /**
     * Through the real review, inside the scrutiny period.
     */
    protected function underReview(Nomination $nomination, User $officer): Nomination
    {
        app(NominationReviewService::class)->start($nomination, $officer);

        return $nomination->fresh();
    }

    protected function approvedCandidate(ElectionPosition $contest, string $name, User $officer, array $attributes = []): Candidate
    {
        $nomination = $this->underReview($this->nominationFor($contest, $attributes + ['snapshot_member_name' => $name]), $officer);
        $review = app(NominationReviewService::class);
        $review->checkDocuments($nomination, true, null, $officer);

        return $review->approve($nomination, $officer);
    }

    protected function rejected(Nomination $nomination, User $officer): Nomination
    {
        app(NominationReviewService::class)->reject($this->underReview($nomination, $officer), 'Not eligible', $officer);

        return $nomination->fresh();
    }

    protected function officerOf(Election $election, User $admin): User
    {
        $officer = $this->electionOfficer();
        app(AssignmentService::class)->assignElectionOfficer($election, $officer, $admin);

        return $officer;
    }

    /**
     * Scrutiny completed, at the Final Candidate Date.
     */
    protected function readyForFinalList(Election $election, User $officer): Election
    {
        app(ElectionLifecycle::class)->completeScrutiny($election, $officer);
        $this->travelTo($election->final_candidates_at);

        return $election->fresh();
    }

    protected function publishFinalList(Election $election, User $maker, User $checker, array $proposed = []): Election
    {
        $approvals = app(ApprovalService::class);
        $approvals->approve($approvals->submit(PublishFinalCandidatesAction::KEY, $election, $proposed, 'Committee decision', $maker), $checker, 'Checked');

        return $election->fresh();
    }

    /**
     * @return list<NominationStatus>
     */
    protected function endedStatuses(): array
    {
        return [NominationStatus::Rejected, NominationStatus::Withdrawn];
    }
}
