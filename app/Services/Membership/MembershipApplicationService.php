<?php

namespace App\Services\Membership;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\Files\PrivateFileStore;
use App\Services\Files\UploadRejected;
use App\Support\RegistrationReference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The online membership application (SRS §4.1–§4.2, C-13).
 *
 * The applicant already has a verified account (Phase 3: name, mobile,
 * email, password, OTP). The application is one Draft per account, saved
 * step by step and resumable:
 *
 *   personal information → documents → membership plan → (payment, Phase 7)
 *   → review → submit → Registration Reference, status Submitted.
 *
 * Only the fifteen SRS §4.1 fields are collected; mobile and email are the
 * account's. Nothing is invented: no age, eligibility or experience rule
 * (BD-02), no re-application after rejection (BD-06).
 */
final class MembershipApplicationService
{
    private const REFERENCE_ATTEMPTS = 5;

    public function __construct(
        private readonly MembershipStatusMachine $status,
        private readonly PrivateFileStore $files,
        private readonly ApplicationChecklist $checklist,
        private readonly MemberProfileWriter $profile,
    ) {}

    public static function forUser(User $user): ?Member
    {
        return Member::query()->where('user_id', $user->getKey())->first();
    }

    /**
     * The user's application, created as a Draft when there is none.
     *
     * @throws ApplicationDenied
     */
    public function start(User $user): Member
    {
        if ($user->isAdministrator()) {
            throw new ApplicationDenied('membership.application.errors.admin_account');
        }

        try {
            return DB::transaction(function () use ($user): Member {
                $existing = Member::query()->where('user_id', $user->getKey())->lockForUpdate()->first();
                if ($existing !== null) {
                    return $existing;
                }

                $member = (new Member)->forceFill([
                    'user_id' => $user->getKey(),
                    'status' => MembershipStatus::Draft,
                    'status_changed_at' => now(),
                ]);
                $member->save();

                $this->status->recordCreated($member, $user);

                return $member;
            });
        } catch (UniqueConstraintViolationException) {
            // A parallel request created it first (members.user_id is unique).
            return Member::query()->where('user_id', $user->getKey())->firstOrFail();
        }
    }

    /**
     * Save the personal-information step (fields 1–4 and 7–13) as Draft.
     *
     * @param  array<string, mixed>  $data  validated ApplicationPersonalRequest data
     *
     * @throws ApplicationDenied
     */
    public function savePersonal(Member $member, array $data): void
    {
        DB::transaction(function () use ($member, $data): void {
            $this->profile->write($this->lockDraft($member), $data);
        });
    }

    /**
     * Store a profile photo or identity proof (fields 14–15). The previous
     * file of that type is kept as history (is_current = false).
     *
     * @throws ApplicationDenied
     * @throws UploadRejected
     */
    public function storeDocument(Member $member, string $type, UploadedFile $file, User $user): MemberDocument
    {
        if (! in_array($type, [MemberDocument::TYPE_PROFILE_PHOTO, MemberDocument::TYPE_IDENTITY_PROOF], true)) {
            throw new ApplicationDenied('membership.application.errors.unknown_document');
        }

        $this->lockDraft($member, lock: false);

        $limits = (array) config("eams.uploads.{$type}", []);
        $upload = $this->files->store(
            $file,
            $type,
            $user,
            (array) ($limits['mime_types'] ?? []),
            array_intersect_key($limits, array_flip(['max_width', 'max_height'])),
            reencodeImage: $type === MemberDocument::TYPE_PROFILE_PHOTO,
        );

        try {
            return DB::transaction(function () use ($member, $type, $upload): MemberDocument {
                $member = $this->lockDraft($member);

                MemberDocument::query()
                    ->where('member_id', $member->getKey())
                    ->where('document_type', $type)
                    ->where('is_current', true)
                    ->update(['is_current' => false, 'updated_at' => now()]);

                $document = (new MemberDocument)->forceFill([
                    'member_id' => $member->getKey(),
                    'document_type' => $type,
                    'file_upload_id' => $upload->getKey(),
                    'review_status' => 'pending',
                    'is_current' => true,
                ]);
                $document->save();

                return $document;
            });
        } catch (Throwable $e) {
            // Do not leave an orphan file behind when the record cannot be written.
            Storage::disk($upload->disk)->delete($upload->path);
            $upload->forceDelete();

            throw $e;
        }
    }

    /**
     * @throws ApplicationDenied
     */
    public function choosePlan(Member $member, MembershipPlan $plan): void
    {
        DB::transaction(function () use ($member, $plan): void {
            $member = $this->lockDraft($member);

            if (! $plan->is_active || $plan->trashed()) {
                throw new ApplicationDenied('membership.application.errors.plan_unavailable');
            }

            if ($member->membership_plan_id !== null && $member->membership_plan_id !== $plan->getKey() && RegistrationPayment::locksPlan($member)) {
                throw new ApplicationDenied('membership.application.errors.plan_locked');
            }

            $member->forceFill(['membership_plan_id' => $plan->getKey()])->save();
        });
    }

    /**
     * Submit the Draft: everything required is present, the plan is active,
     * the fee (if any) is paid. Generates the Registration Reference and moves
     * the application to Submitted. Pending Verification follows in Phase 8.
     *
     * @throws ApplicationDenied
     */
    public function submit(Member $member, User $user): Member
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($member, $user): Member {
                    $member = $this->lockDraft($member);

                    if ($member->user_id !== $user->getKey()) {
                        throw new ApplicationDenied('membership.application.errors.not_yours');
                    }

                    $blockers = $this->checklist->blockers($member);
                    if ($blockers !== []) {
                        throw new ApplicationDenied('membership.application.errors.incomplete', $blockers);
                    }

                    $reference = RegistrationReference::generate();
                    $member->forceFill(['registration_reference' => $reference, 'submitted_at' => now()]);

                    $this->status->transition($member, MembershipStatus::Submitted, $user, null, [
                        'registration_reference' => $reference,
                        'membership_plan_id' => $member->membership_plan_id,
                        'payment' => RegistrationPayment::status($member),
                        'mobile_verified' => $user->mobile_verified_at !== null,
                    ]);

                    return $member;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::REFERENCE_ATTEMPTS) {
                    throw $e;
                }
                // Reference collision (50 random bits) — try a new one.
            }
        }
    }

    /**
     * Re-read the application (row-locked inside a transaction) and make sure
     * it is still an editable Draft.
     *
     * @throws ApplicationDenied
     */
    private function lockDraft(Member $member, bool $lock = true): Member
    {
        $query = Member::query()->whereKey($member->getKey());
        $fresh = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();

        if (! $fresh->isDraft()) {
            throw new ApplicationDenied('membership.application.errors.not_editable');
        }

        return $fresh;
    }
}
