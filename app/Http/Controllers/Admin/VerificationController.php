<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminAssignment;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Membership\CardService;
use App\Services\Membership\RegistrationPayment;
use App\Services\Membership\VerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Verification queue and membership decisions (roadmap Phase 8). Route
 * middleware checks MemberPolicy (permission + assignment) for every action.
 */
class VerificationController extends Controller
{
    private const OPEN = [MembershipStatus::Submitted, MembershipStatus::PendingVerification];

    public function __construct(private readonly VerificationService $verification) {}

    public function index(Request $request): View
    {
        // C-05: general search plus a status filter only — no profile filters.
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::in(array_map(fn (MembershipStatus $s) => $s->value, self::OPEN))],
        ]);

        /** @var User $user */
        $user = $request->user();

        $query = Member::query()->with(['user', 'membershipPlan'])
            ->whereIn('status', filled($filters['status'] ?? null) ? [$filters['status']] : self::OPEN)
            ->orderBy('submitted_at')
            ->orderBy('id');

        if (! $user->isSuperAdmin()) {
            $query->whereIn('id', AdminAssignment::query()
                ->select('subject_id')
                ->where('user_id', $user->getKey())
                ->where('assignment_type', AdminAssignment::TYPE_MEMBER_VERIFICATION)
                ->where('subject_type', (new Member)->getMorphClass())
                ->whereNull('revoked_at'));
        }

        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(fn (Builder $b) => $b->where('full_name', 'like', $like)
                ->orWhere('registration_reference', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u->where('mobile', 'like', $like)->orWhere('email', 'like', $like)));
        }

        $members = $query->paginate(25)->withQueryString();

        return view('admin.verification.index', [
            'members' => $members,
            'filters' => $filters,
            'statuses' => self::OPEN,
            'officers' => $this->activeAssignments($members->getCollection()->modelKeys())->groupBy('subject_id'),
        ]);
    }

    public function show(Request $request, Member $member): View
    {
        abort_if($member->isDraft(), 404);

        /** @var User $user */
        $user = $request->user();
        $member->load(['user', 'gender', 'educationQualification', 'profession', 'designation', 'membershipPlan', 'address.location.parent.parent']);

        $assignments = $this->activeAssignments([$member->getKey()]);
        $canSeeDocuments = $user->can('viewDocuments', $member);

        return view('admin.verification.show', [
            'member' => $member,
            'documents' => $canSeeDocuments ? [
                MemberDocument::TYPE_PROFILE_PHOTO => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->load(['fileUpload', 'reviewedBy']),
                MemberDocument::TYPE_IDENTITY_PROOF => $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)?->load(['fileUpload', 'reviewedBy']),
            ] : [],
            'assignments' => $assignments,
            'eligibleOfficers' => $user->can('assignVerifier', $member) ? User::query()
                ->whereIn('role_id', Role::query()->where('slug', Role::VERIFICATION_OFFICER)->select('id'))
                ->where('account_status', User::STATUS_ACTIVE)
                ->whereNotIn('id', $assignments->pluck('user_id'))
                ->orderBy('name')
                ->get() : collect(),
            'history' => $member->statusHistory()->with('changedBy')->orderBy('id')->get(),
            'blockers' => $this->verification->approvalBlockers($member),
            'payment' => RegistrationPayment::status($member),
            'paymentNeedsReview' => $member->registrationPayments()->where('metadata->review_required', true)->exists(),
            'open' => in_array($member->status, self::OPEN, true),
            'card' => CardService::current($member),
        ]);
    }

    public function assign(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')]], [], ['user_id' => __('verification.officer')]);

        return $this->attempt($member, fn () => $this->verification->assign($member, User::query()->findOrFail((int) $data['user_id']), $request->user()), 'verification.assigned');
    }

    public function unassign(Request $request, Member $member, AdminAssignment $assignment, AssignmentService $assignments): RedirectResponse
    {
        abort_unless($assignment->assignment_type === AdminAssignment::TYPE_MEMBER_VERIFICATION
            && $assignment->subject_type === $member->getMorphClass()
            && (int) $assignment->subject_id === $member->getKey(), 404);

        $assignments->revoke($assignment, $request->user());

        return back()->with('status', __('verification.unassigned'));
    }

    public function start(Request $request, Member $member): RedirectResponse
    {
        return $this->attempt($member, fn () => $this->verification->startVerification($member, $request->user()), 'verification.started');
    }

    public function reviewDocument(Request $request, Member $member, MemberDocument $document): RedirectResponse
    {
        abort_unless($document->member_id === $member->getKey(), 404);

        $data = $request->validate([
            'verified' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['note' => __('verification.note')]);

        return $this->attempt($member, fn () => $this->verification->reviewDocument($member, $document, (bool) $data['verified'], $data['note'] ?? null, $request->user()), 'verification.document_saved');
    }

    public function approve(Request $request, Member $member): RedirectResponse
    {
        return $this->attempt($member, fn () => $this->verification->approve($member, $request->user()), 'verification.approved', toQueue: true);
    }

    public function reject(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate([
            'reason' => [config('eams.membership.rejection_reason_required', true) ? 'required' : 'nullable', 'string', 'max:1000'],
        ], [], ['reason' => __('verification.reason')]);

        return $this->attempt($member, fn () => $this->verification->reject($member, $data['reason'] ?? null, $request->user()), 'verification.rejected', toQueue: true);
    }

    private function attempt(Member $member, callable $action, string $successKey, bool $toQueue = false): RedirectResponse
    {
        try {
            $action();
        } catch (AdminActionDenied $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        // After a decision the officer's access ends, so return to the queue.
        return ($toQueue ? redirect()->route('admin.verification.index') : redirect()->route('admin.verification.show', $member))
            ->with('status', __($successKey));
    }

    /**
     * @param  array<int, int|string>  $memberIds
     * @return \Illuminate\Database\Eloquent\Collection<int, AdminAssignment>
     */
    private function activeAssignments(array $memberIds)
    {
        return AdminAssignment::query()
            ->with('user')
            ->where('assignment_type', AdminAssignment::TYPE_MEMBER_VERIFICATION)
            ->where('subject_type', (new Member)->getMorphClass())
            ->whereIn('subject_id', $memberIds)
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get();
    }
}
