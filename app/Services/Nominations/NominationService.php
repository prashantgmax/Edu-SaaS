<?php

namespace App\Services\Nominations;

use App\Enums\ElectionStatus;
use App\Enums\MembershipStatus;
use App\Enums\NominationStatus;
use App\Models\AdminAssignment;
use App\Models\Candidate;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\FileUpload;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Nomination;
use App\Models\NominationDocument;
use App\Models\User;
use App\Notifications\Nominations\NominationSubmitted;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Files\PrivateFileStore;
use App\Services\Files\UploadRejected;
use App\Support\Elections\ElectionRules;
use App\Support\Elections\NominationFee;
use App\Support\Html\ManifestoHtml;
use App\Support\Money;
use App\Support\NominationNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Candidate nomination (SRS §9.1–§9.3, roadmap Phase 14).
 *
 *  - Only Approved members, only inside the nomination window (server time),
 *    one nomination per post, and only one post per election unless the
 *    election's rule allows more (BD-14, interim: not allowed).
 *  - Six form fields; the member's details are copied from the profile at
 *    submission and never entered again (§9.1).
 *  - No fee → Submitted with its Nomination ID. Fee → Payment Pending; the ID
 *    is given when the payment is confirmed (§9.2 steps 4–5).
 *  - Nothing is editable after submission (BD-15).
 */
final class NominationService
{
    public const DOCUMENT_PURPOSE = 'nomination_document';

    private const ID_ATTEMPTS = 5;

    /** Nominations that are still in the race. */
    private const ENDED = [NominationStatus::Rejected, NominationStatus::Withdrawn];

    public function __construct(
        private readonly NominationStatusMachine $status,
        private readonly PrivateFileStore $files,
        private readonly AuditLogger $audit,
        private readonly AssignmentService $assignments,
    ) {}

    /**
     * Elections and posts this member may nominate for right now.
     *
     * @return Collection<int, Election> with only the possible posts loaded as "positions"
     */
    public function eligibleElections(Member $member): Collection
    {
        if (! self::isEligibleMember($member)) {
            return collect();
        }

        return Election::query()
            ->whereIn('status', [ElectionStatus::Published, ElectionStatus::NominationOpen])
            ->with('positions.position')->orderBy('nomination_ends_at')->orderBy('id')->get()
            ->filter(fn (Election $election): bool => ElectionLifecycle::nominationsOpen($election))
            ->each(fn (Election $election) => $election->setRelation('positions', $election->positions
                ->filter(fn (ElectionPosition $contest): bool => $this->problem($member, $election, $contest) === null)->values()))
            ->filter(fn (Election $election): bool => $election->positions->isNotEmpty())
            ->values();
    }

    /**
     * Why this member cannot nominate for this post now (null = possible).
     */
    public function problem(Member $member, Election $election, ElectionPosition $contest): ?string
    {
        if (! self::isEligibleMember($member)) {
            return 'nominations.errors.not_eligible';
        }
        if (! ElectionLifecycle::nominationsOpen($election)) {
            return 'nominations.errors.not_open';
        }
        if ($contest->election_id !== $election->getKey() || ! $contest->position?->is_active) {
            return 'nominations.errors.post_unavailable';
        }
        if (NominationFee::for($election, $contest) === null) {
            return 'nominations.errors.fee_undecided';
        }

        $own = Nomination::query()->where('member_id', $member->getKey())->where('election_id', $election->getKey())->get(['id', 'election_position_id', 'status']);
        if ($own->contains('election_position_id', $contest->getKey())) {
            return 'nominations.errors.duplicate';
        }
        if ($own->contains(fn (Nomination $n): bool => ! in_array($n->status, self::ENDED, true))
            && ElectionRules::value($election, ElectionRules::ALLOW_MULTIPLE_POSTS) !== true) {
            return 'nominations.errors.one_post';
        }

        return null;
    }

    /**
     * Approved — which excludes Suspended and Expired (SRS §9.3). Further
     * criteria per post are checked by the reviewers (BD-13).
     */
    public static function isEligibleMember(Member $member): bool
    {
        return $member->status === MembershipStatus::Approved;
    }

    /**
     * Submit the six-field form.
     *
     * @param  list<UploadedFile>  $documents
     *
     * @throws NominationDenied
     * @throws UploadRejected
     */
    public function submit(Member $member, Election $election, ElectionPosition $contest, string $manifesto, string $introduction, array $documents, User $user): Nomination
    {
        if ($member->user_id !== $user->getKey()) {
            throw new NominationDenied('nominations.errors.not_yours');
        }
        // Before any file is stored; checked again under the lock.
        $contest->loadMissing('position');
        if (($problem = $this->problem($member, $election, $contest)) !== null) {
            throw new NominationDenied($problem);
        }

        $manifesto = ManifestoHtml::clean($manifesto);
        $uploads = [];

        try {
            foreach (array_values($documents) as $document) {
                $uploads[] = $this->files->store($document, self::DOCUMENT_PURPOSE, $user,
                    (array) config('eams.uploads.nomination_document.mime_types', []),
                    array_intersect_key((array) config('eams.uploads.nomination_document', []), array_flip(['max_width', 'max_height'])));
            }

            return DB::transaction(fn (): Nomination => $this->create($member, $election, $contest, $manifesto, $introduction, $uploads, $user));
        } catch (Throwable $e) {
            foreach ($uploads as $upload) {
                Storage::disk($upload->disk)->delete($upload->path);
                FileUpload::query()->whereKey($upload->getKey())->forceDelete();
            }

            throw $e instanceof UniqueConstraintViolationException ? new NominationDenied('nominations.errors.duplicate') : $e;
        }
    }

    /**
     * The fee was paid: Submitted, with the Nomination ID. The caller holds
     * the nomination row lock inside its transaction.
     *
     * @return string|null a problem key when the nomination cannot be submitted any more
     */
    public function confirmPayment(Nomination $locked, bool $inTime): ?string
    {
        if ($locked->status !== NominationStatus::PaymentPending) {
            return 'nomination_not_waiting';
        }

        $election = Election::query()->whereKey($locked->election_id)->sharedLock()->firstOrFail();
        $member = Member::query()->whereKey($locked->member_id)->lockForUpdate()->firstOrFail();

        if (! self::isEligibleMember($member)) {
            return 'member_not_eligible';
        }
        // Once scrutiny is completed nothing new can be submitted.
        if ($election->status->reached(ElectionStatus::WithdrawalPeriod) || (! $inTime && ! ElectionLifecycle::nominationsOpen($election))) {
            return 'nomination_closed';
        }

        $this->giveNumber($locked);
        $this->status->transition($locked, NominationStatus::Submitted, $member->user, null, ['nomination_id' => $locked->nomination_id]);
        $this->submitted($locked, $member->user);

        return null;
    }

    /**
     * The candidate withdraws, without approval, until the Withdrawal Date
     * (BD-16, interim). Final: the same post cannot be applied for again.
     *
     * @throws NominationDenied
     */
    public function withdraw(Nomination $nomination, ?string $reason, User $user): void
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        DB::transaction(function () use ($nomination, $reason, $user): void {
            $election = Election::query()->whereKey($nomination->election_id)->sharedLock()->firstOrFail();
            $locked = Nomination::query()->whereKey($nomination->getKey())->lockForUpdate()->firstOrFail();
            if (Member::query()->whereKey($locked->member_id)->value('user_id') !== $user->getKey()) {
                throw new NominationDenied('nominations.errors.not_yours');
            }
            if (! NominationStatusMachine::canMove($locked->status, NominationStatus::Withdrawn)) {
                throw new NominationDenied('nominations.errors.not_withdrawable');
            }
            if (! ElectionLifecycle::withdrawalOpen($election)) {
                throw new NominationDenied('nominations.errors.withdrawal_closed');
            }

            $from = $locked->status;
            $locked->forceFill(['withdrawn_at' => now(), 'withdrawal_reason' => $reason]);
            $this->status->transition($locked, NominationStatus::Withdrawn, $user, $reason);
            Candidate::query()->where('nomination_id', $locked->getKey())->update(['status' => Candidate::STATUS_WITHDRAWN, 'withdrawn_at' => now()]);
            $this->assignments->closeTasks($locked, AdminAssignment::TYPE_NOMINATION_REVIEW, $user, 'withdrawn');

            $this->audit->record('nominations', 'nomination.withdrawn', $locked,
                old: ['status' => $from->value], new: ['status' => NominationStatus::Withdrawn->value, 'nomination_number' => $locked->nomination_id, 'post_id' => $locked->election_position_id],
                reason: $reason, electionId: $locked->election_id, actor: $user);
        }, 3);
    }

    /**
     * @param  list<FileUpload>  $uploads
     */
    private function create(Member $member, Election $election, ElectionPosition $contest, string $manifesto, string $introduction, array $uploads, User $user): Nomination
    {
        // One member's nominations one after the other; everything is checked on current data.
        $election = Election::query()->whereKey($election->getKey())->sharedLock()->firstOrFail();
        $member = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
        $contest = ElectionPosition::query()->with('position')->whereKey($contest->getKey())->firstOrFail();
        if (($problem = $this->problem($member, $election, $contest)) !== null) {
            throw new NominationDenied($problem);
        }

        $fee = (string) NominationFee::for($election, $contest);
        $free = Money::isZero($fee);
        $nomination = (new Nomination)->forceFill([
            'election_id' => $election->getKey(),
            'election_position_id' => $contest->getKey(),
            'member_id' => $member->getKey(),
            'manifesto' => $manifesto,
            'candidate_introduction' => $introduction,
            'fee_amount' => $fee,
            'currency' => $election->currency,
            'submitted_at' => $free ? now() : null,
        ] + $this->snapshot($member, $user));

        $this->status->create($nomination, $free ? NominationStatus::Submitted : NominationStatus::PaymentPending, $user);
        foreach ($uploads as $i => $upload) {
            (new NominationDocument)->forceFill(['nomination_id' => $nomination->getKey(), 'file_upload_id' => $upload->getKey(), 'sort_order' => $i + 1])->save();
        }

        if ($free) {
            $this->giveNumber($nomination);
            $this->submitted($nomination, $user);
        } else {
            $this->audit->record('nominations', 'nomination.payment_pending', $nomination, new: ['post_id' => $contest->getKey(), 'fee' => $fee], electionId: $election->getKey(), actor: $user);
        }

        return $nomination;
    }

    /**
     * SRS §9.1: copied from the registration profile, read-only.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Member $member, User $user): array
    {
        $member->load(['designation', 'address']);
        $address = $member->address;
        $designation = $member->designation?->code === 'other' && filled($member->designation_other) ? $member->designation_other : $member->designation?->name_en;

        return [
            'snapshot_member_name' => $member->full_name,
            'snapshot_membership_id' => $member->membership_id,
            'snapshot_mobile' => $user->mobile,
            'snapshot_email' => $user->email,
            'snapshot_photo_file_upload_id' => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->file_upload_id,
            'snapshot_address' => $address === null ? null : trim($address->address."\n".$address->pin_code),
            'snapshot_institution_name' => $member->institution_name,
            'snapshot_designation' => $designation === null ? null : mb_substr($designation, 0, 150),
        ];
    }

    private function giveNumber(Nomination $nomination): void
    {
        for ($attempt = 1; ; $attempt++) {
            $number = NominationNumber::generate();
            if (! Nomination::query()->where('nomination_id', $number)->exists()) {
                $nomination->forceFill(['nomination_id' => $number, 'submitted_at' => $nomination->submitted_at ?? now()])->save();

                return;
            }
            if ($attempt >= self::ID_ATTEMPTS) {
                throw new \RuntimeException('No free Nomination ID.');
            }
        }
    }

    private function submitted(Nomination $nomination, ?User $user): void
    {
        $this->audit->record('nominations', 'nomination.submitted', $nomination,
            new: ['nomination_number' => $nomination->nomination_id, 'post_id' => $nomination->election_position_id, 'fee' => (string) $nomination->fee_amount],
            electionId: $nomination->election_id, actor: $user);

        DB::afterCommit(fn () => $user?->notify(new NominationSubmitted($nomination)));
    }
}
