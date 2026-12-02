<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ElectionStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\ElectionResultLog;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Results\ApproveResultAction;
use App\Services\Results\PublishResultAction;
use App\Services\Results\ResolveTieAction;
use App\Services\Results\ResultService;
use App\Services\Voting\BallotBoxCheck;
use App\Support\Elections\ElectionResults;
use App\Support\Elections\ElectionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Count, verification, decisions, approval and publication of the result of
 * one election (SRS §12, §14). ElectionPolicy via route middleware.
 */
class ResultController extends Controller
{
    public function __construct(private readonly ResultService $results, private readonly ApprovalService $approvals) {}

    public function index(Election $election, BallotBoxCheck $boxes): View
    {
        $pending = fn (string $key): ?ApprovalRequest => ApprovalRequest::query()->where('action_key', $key)->where('subject_type', $election->getMorphClass())
            ->where('subject_id', $election->getKey())->where('status', ApprovalRequest::STATUS_PENDING)->latest('id')->first();

        $check = $election->status->reached(ElectionStatus::VotingClosed) ? $boxes->check($election) : [];

        return view('admin.elections.results', [
            'election' => $election,
            'contests' => $election->status->reached(ElectionStatus::VotingOpen) ? ElectionResults::contests($election) : collect(),
            'eligible' => ElectionResults::eligible($election),
            'boxes' => collect($check)->keyBy('contest_id'),
            'countBlockers' => $this->results->countBlockers($election, $check),
            'verified' => ResultService::isVerified($election),
            'pendingContests' => ResultService::pendingContests($election),
            'approveBlockers' => ApproveResultAction::blockers($election),
            'publishBlockers' => PublishResultAction::blockers($election),
            'approved' => ApproveResultAction::isApproved($election),
            'requests' => collect([ResolveTieAction::KEY, ApproveResultAction::KEY, PublishResultAction::KEY])->mapWithKeys(fn (string $key): array => [$key => $pending($key)]),
            'tieRule' => ElectionRules::value($election, ElectionRules::TIE_BREAKING),
            'logs' => ElectionResultLog::query()->where('election_id', $election->getKey())->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function count(Request $request, Election $election): RedirectResponse
    {
        try {
            $this->results->count($election, $request->user());
        } catch (AdminActionDenied $e) {
            return $this->back($election)->with('error', $e->userMessage());
        }

        return $this->back($election)->with('status', __('election_results.counted'));
    }

    public function verify(Request $request, Election $election): RedirectResponse
    {
        try {
            $same = $this->results->verify($election, $request->user());
        } catch (AdminActionDenied $e) {
            return $this->back($election)->with('error', $e->userMessage());
        }

        return $same ? $this->back($election)->with('status', __('election_results.verified')) : $this->back($election)->with('error', __('election_results.errors.not_reproduced'));
    }

    public function resolveTie(Request $request, Election $election): RedirectResponse
    {
        $data = $request->validate([
            'contest' => ['required', 'integer'],
            'winners' => ['required', 'array', 'max:50'],
            'winners.*' => ['integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ], [], ['winners' => __('election_results.tie.elected'), 'reason' => __('approvals.reason')]);

        return $this->submit($request, $election, ResolveTieAction::KEY, ['contest' => (int) $data['contest'], 'winners' => $data['winners']], $data['reason'], 'election_results.tie.');
    }

    public function approve(Request $request, Election $election): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [], ['reason' => __('approvals.reason')]);

        return $this->submit($request, $election, ApproveResultAction::KEY, [], $data['reason'], 'election_results.approval_');
    }

    public function publish(Request $request, Election $election): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']], [], ['reason' => __('approvals.reason')]);

        return $this->submit($request, $election, PublishResultAction::KEY, [], $data['reason'], 'election_results.publication_');
    }

    /**
     * @param  array<string, mixed>  $proposed
     */
    private function submit(Request $request, Election $election, string $key, array $proposed, string $reason, string $messages): RedirectResponse
    {
        try {
            $approval = $this->approvals->submit($key, $election, $proposed, $reason, $request->user());
        } catch (AdminActionDenied $e) {
            return $this->back($election)->withInput()->with('error', $e->userMessage());
        }

        return $this->back($election)->with('status', __($messages.($approval === null ? 'done' : 'requested')));
    }

    private function back(Election $election): RedirectResponse
    {
        return redirect()->route('admin.elections.results', $election);
    }
}
