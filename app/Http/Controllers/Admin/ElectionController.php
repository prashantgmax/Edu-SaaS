<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ElectionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ElectionRequest;
use App\Jobs\AnnounceElection;
use App\Models\AdminAssignment;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\ElectionLevel;
use App\Models\ElectionRule;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Elections\ElectionAnnouncement;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionService;
use App\Services\Elections\PublishElectionAction;
use App\Support\Elections\ElectionLocks;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Election management (SRS §8), scoped by ElectionPolicy: Super Admin all,
 * an Election Officer only assigned ones.
 */
class ElectionController extends Controller
{
    public function __construct(private readonly ElectionService $elections) {}

    public function index(Request $request, AssignmentService $assignments): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('admin.elections.index', [
            'elections' => $assignments->scopedElections($user)->latest('id')->paginate(25),
            'isSuperAdmin' => $user->isSuperAdmin(),
        ]);
    }

    public function create(): View
    {
        return view('admin.elections.form', ['election' => null, 'levels' => $this->levels()]);
    }

    public function store(ElectionRequest $request): RedirectResponse
    {
        $election = $this->elections->create($request->electionData(), $request->user());

        return redirect()->route('admin.elections.show', $election)->with('status', __('elections.created'));
    }

    public function show(Request $request, Election $election): View
    {
        /** @var User $user */
        $user = $request->user();
        $election->load(['electionLevel', 'positions.position', 'statusHistory' => fn ($history) => $history->with('changedBy')->orderBy('id')]);

        $officers = AdminAssignment::query()
            ->with('user')
            ->where('election_id', $election->getKey())
            ->where('assignment_type', AdminAssignment::TYPE_ELECTION_OFFICER)
            ->whereNull('revoked_at')
            ->latest('assigned_at')
            ->get();

        $candidates = $user->can('assignOfficers', $election)
            ? User::query()
                ->whereIn('role_id', Role::query()->where('slug', Role::ELECTION_OFFICER)->select('id'))
                ->where('account_status', User::STATUS_ACTIVE)
                ->whereNotIn('id', $officers->pluck('user_id'))
                ->orderBy('name')
                ->get()
            : collect();

        $draft = $election->status === ElectionStatus::Draft;

        return view('admin.elections.show', [
            'election' => $election,
            'officers' => $officers,
            'eligibleOfficers' => $candidates,
            'feesLocked' => ElectionLocks::isLocked($election, ElectionLocks::FEES),
            'positionsLocked' => ElectionLocks::isLocked($election, ElectionLocks::POSITIONS),
            'editable' => ! ElectionLocks::isLocked($election, ElectionLocks::DETAILS) || ! ElectionLocks::isLocked($election, ElectionLocks::SCHEDULE),
            'availablePositions' => Position::query()->where('is_active', true)->where('election_level_id', $election->election_level_id)
                ->whereNotIn('id', $election->positions->pluck('position_id'))->orderBy('sort_order')->get(),
            'rules' => ElectionRule::query()->where('election_id', $election->getKey())->get(),
            'draft' => $draft,
            'blockers' => $draft ? ElectionService::publishBlockers($election) : [],
            'pendingRequest' => ApprovalRequest::query()->where('action_key', PublishElectionAction::KEY)->where('subject_type', $election->getMorphClass())
                ->where('subject_id', $election->getKey())->where('status', ApprovalRequest::STATUS_PENDING)->latest('id')->first(),
            'canAnnounce' => ! $draft && ! AnnounceElection::wasAnnounced($election->getKey()) && ! $election->status->reached(ElectionStatus::VotingClosed),
        ]);
    }

    public function edit(Election $election): View|RedirectResponse
    {
        $locked = [
            'details' => ElectionLocks::isLocked($election, ElectionLocks::DETAILS),
            'schedule' => ElectionLocks::isLocked($election, ElectionLocks::SCHEDULE),
        ];
        if ($locked['details'] && $locked['schedule']) {
            return redirect()->route('admin.elections.show', $election)->with('error', __('elections.errors.locked'));
        }

        return view('admin.elections.form', ['election' => $election, 'levels' => $this->levels(), 'locked' => $locked]);
    }

    public function update(ElectionRequest $request, Election $election): RedirectResponse
    {
        try {
            $this->elections->update($election, $request->electionData(), $request->user());
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.show', $election)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.show', $election)->with('status', __('elections.updated'));
    }

    /**
     * Nomination fee of the election and of single posts (SRS §9.3).
     */
    public function fees(Request $request, Election $election): RedirectResponse
    {
        $money = function (string $attribute, mixed $value, Closure $fail): void {
            if (! Money::isValid($value)) {
                $fail('validation.money')->translate();
            }
        };
        $data = $request->validate([
            'fee' => ['nullable', 'string', $money],
            'posts' => ['array'],
            'posts.*' => ['nullable', 'string', $money],
        ], [], ['fee' => __('nominations.fees.election'), 'posts.*' => __('nominations.fees.title')]);

        try {
            $this->elections->setFees($election, $data['fee'] ?? null, (array) ($data['posts'] ?? []), $request->user());
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.show', $election)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.show', $election)->with('status', __('nominations.fees.saved'));
    }

    /**
     * Ask for publication: a second person approves (SRS §14).
     */
    public function publish(Request $request, Election $election, ApprovalService $approvals): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [], ['reason' => __('approvals.reason')]);

        try {
            $approval = $approvals->submit(PublishElectionAction::KEY, $election, [], $data['reason'], $request->user());
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.show', $election)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.show', $election)->with('status', __($approval === null ? 'elections.published' : 'elections.publish_requested'));
    }

    /**
     * The announcement could not be sent when the election was published.
     */
    public function announce(Election $election): RedirectResponse
    {
        if ($election->status === ElectionStatus::Draft || $election->status->reached(ElectionStatus::VotingClosed) || AnnounceElection::wasAnnounced($election->getKey())) {
            return redirect()->route('admin.elections.show', $election)->with('error', __('elections.errors.not_announceable'));
        }
        if (! ElectionAnnouncement::possible()) {
            return redirect()->route('admin.elections.show', $election)->with('error', __('elections.errors.no_channel'));
        }

        AnnounceElection::dispatch($election->getKey());

        return redirect()->route('admin.elections.show', $election)->with('status', __('elections.announcing'));
    }

    /**
     * @return \Illuminate\Support\Collection<int, ElectionLevel>
     */
    private function levels()
    {
        return ElectionLevel::query()->where('is_active', true)->orderBy('sort_order')->get();
    }
}
