<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NominationStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminAssignment;
use App\Models\Election;
use App\Models\Nomination;
use App\Models\NominationDocument;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Audit\AuditLogger;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Files\PrivateFileStore;
use App\Services\Nominations\NominationReviewService;
use App\Support\Elections\ElectionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Nomination review (SRS §9.2, §14; roadmap Phase 15). Route middleware checks
 * NominationPolicy (permission + assignment) for every action; the list is
 * scoped by AssignmentService.
 */
class NominationController extends Controller
{
    public function __construct(private readonly NominationReviewService $review) {}

    public function index(Request $request, AssignmentService $assignments): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'election' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', Rule::in(array_column(NominationStatus::cases(), 'value'))],
        ]);

        /** @var User $user */
        $user = $request->user();
        $scope = $assignments->scopedNominations($user);

        $query = (clone $scope)->with(['election', 'electionPosition.position'])
            ->whereIn('status', filled($filters['status'] ?? null) ? [$filters['status']] : NominationReviewService::OPEN)
            ->orderBy('submitted_at')->orderBy('id');
        if (filled($filters['election'] ?? null)) {
            $query->where('election_id', (int) $filters['election']);
        }
        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(fn (Builder $b) => $b->where('snapshot_member_name', 'like', $like)
                ->orWhere('snapshot_membership_id', 'like', $like)->orWhere('nomination_id', 'like', $like));
        }

        $nominations = $query->paginate(25)->withQueryString();

        return view('admin.nominations.index', [
            'nominations' => $nominations,
            'filters' => $filters,
            'elections' => Election::query()->whereIn('id', (clone $scope)->select('election_id'))->orderByDesc('id')->get(),
            'officers' => $this->activeAssignments($nominations->getCollection()->modelKeys())->groupBy('subject_id'),
        ]);
    }

    public function show(Request $request, Nomination $nomination): View
    {
        /** @var User $user */
        $user = $request->user();
        $nomination->load(['election', 'electionPosition.position', 'documents.fileUpload', 'decidedBy', 'statusHistory' => fn ($history) => $history->with('changedBy')->orderBy('id')]);
        $assignments = $this->activeAssignments([$nomination->getKey()]);
        $open = in_array($nomination->status, NominationReviewService::OPEN, true);
        $check = NominationReviewService::latestCheck($nomination);

        return view('admin.nominations.show', [
            'nomination' => $nomination,
            'open' => $open,
            'scrutinyOpen' => ElectionLifecycle::scrutinyOpen($nomination->election),
            'check' => $check,
            'checkedBy' => $check === null ? null : User::query()->find($check->actor_user_id)?->name,
            'blockers' => $open ? NominationReviewService::approvalBlockers($nomination, $nomination->election) : [],
            'feeSettled' => NominationReviewService::feeSettled($nomination),
            'criteria' => array_filter([
                ElectionRules::value($nomination->election, ElectionRules::CANDIDATE_ELIGIBILITY),
                ElectionRules::value($nomination->election, ElectionRules::CANDIDATE_ELIGIBILITY, $nomination->election_position_id),
            ]),
            'assignments' => $assignments,
            'eligibleOfficers' => $open && $user->can('assignReviewer', $nomination) ? User::query()
                ->whereIn('role_id', Role::query()->where('slug', Role::VERIFICATION_OFFICER)->select('id'))
                ->where('account_status', User::STATUS_ACTIVE)
                ->whereNotIn('id', $assignments->pluck('user_id'))
                ->orderBy('name')->get() : collect(),
        ]);
    }

    public function photo(Nomination $nomination, PrivateFileStore $files): StreamedResponse
    {
        return $files->response($nomination->snapshotPhoto()->firstOrFail());
    }

    public function document(Nomination $nomination, int $document, PrivateFileStore $files, AuditLogger $audit): StreamedResponse
    {
        $row = NominationDocument::query()->where('nomination_id', $nomination->getKey())->findOrFail($document);

        $audit->record('nominations', 'nomination.document_viewed', $nomination, new: ['document_id' => $row->getKey()], electionId: $nomination->election_id);

        return $files->response($row->fileUpload()->firstOrFail());
    }

    public function assign(Request $request, Nomination $nomination): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')]], [], ['user_id' => __('verification.officer')]);

        return $this->attempt($nomination, fn () => $this->review->assign($nomination, User::query()->findOrFail((int) $data['user_id']), $request->user()), 'nominations.review.assigned');
    }

    public function unassign(Request $request, Nomination $nomination, AdminAssignment $assignment, AssignmentService $assignments): RedirectResponse
    {
        abort_unless($assignment->assignment_type === AdminAssignment::TYPE_NOMINATION_REVIEW
            && $assignment->subject_type === $nomination->getMorphClass()
            && (int) $assignment->subject_id === $nomination->getKey(), 404);

        $assignments->revoke($assignment, $request->user());

        return redirect()->route('admin.nominations.show', $nomination)->with('status', __('verification.unassigned'));
    }

    public function start(Request $request, Nomination $nomination): RedirectResponse
    {
        return $this->attempt($nomination, fn () => $this->review->start($nomination, $request->user()), 'nominations.review.started');
    }

    public function check(Request $request, Nomination $nomination): RedirectResponse
    {
        $data = $request->validate([
            'in_order' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['in_order' => __('nominations.review.check'), 'note' => __('verification.note')]);

        return $this->attempt($nomination, fn () => $this->review->checkDocuments($nomination, (bool) $data['in_order'], $data['note'] ?? null, $request->user()), 'nominations.review.checked');
    }

    public function approve(Request $request, Nomination $nomination): RedirectResponse
    {
        return $this->attempt($nomination, fn () => $this->review->approve($nomination, $request->user()), 'nominations.review.approved', toQueue: true);
    }

    public function reject(Request $request, Nomination $nomination): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [], ['reason' => __('verification.reason')]);

        return $this->attempt($nomination, fn () => $this->review->reject($nomination, $data['reason'], $request->user()), 'nominations.review.rejected', toQueue: true);
    }

    private function attempt(Nomination $nomination, callable $action, string $successKey, bool $toQueue = false): RedirectResponse
    {
        try {
            $action();
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.nominations.show', $nomination)->withInput()->with('error', $e->userMessage());
        }

        // After a decision an assigned officer's access ends, so return to the queue.
        return ($toQueue ? redirect()->route('admin.nominations.index', ['election' => $nomination->election_id]) : redirect()->route('admin.nominations.show', $nomination))
            ->with('status', __($successKey));
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return \Illuminate\Database\Eloquent\Collection<int, AdminAssignment>
     */
    private function activeAssignments(array $ids)
    {
        return AdminAssignment::query()->with('user')
            ->where('assignment_type', AdminAssignment::TYPE_NOMINATION_REVIEW)
            ->where('subject_type', (new Nomination)->getMorphClass())
            ->whereIn('subject_id', $ids)->whereNull('revoked_at')->orderBy('id')->get();
    }
}
