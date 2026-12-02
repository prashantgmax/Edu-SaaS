<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ElectionStatus;
use App\Enums\NominationStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Election;
use App\Models\Nomination;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalService;
use App\Services\Elections\ElectionLifecycle;
use App\Services\Elections\PublishFinalCandidatesAction;
use App\Support\Elections\CandidateList;
use App\Support\Elections\ElectionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Scrutiny overview and final candidate list of one election (SRS §9.2, §14;
 * roadmap Phase 15). Authorization: ElectionPolicy via route middleware.
 */
class CandidateController extends Controller
{
    public function index(Election $election): View
    {
        $counts = Nomination::query()->where('election_id', $election->getKey())
            ->selectRaw('election_position_id, status, count(*) as total')->groupBy('election_position_id', 'status')->toBase()->get();

        $byPost = [];
        foreach ($counts as $row) {
            $byPost[(int) $row->election_position_id][(string) $row->status] = (int) $row->total;
        }

        return view('admin.elections.candidates', [
            'election' => $election,
            'contests' => CandidateList::contests($election),
            'counts' => $byPost,
            'statuses' => NominationStatus::cases(),
            'published' => CandidateList::isPublished($election),
            'ballotOrder' => ElectionRules::value($election, ElectionRules::BALLOT_ORDER),
            'inScrutiny' => $election->status->reached(ElectionStatus::Published) && ! $election->status->reached(ElectionStatus::WithdrawalPeriod),
            'scrutinyBlockers' => ElectionLifecycle::scrutinyBlockers($election),
            'blockers' => PublishFinalCandidatesAction::blockers($election),
            'pendingRequest' => ApprovalRequest::query()->where('action_key', PublishFinalCandidatesAction::KEY)->where('subject_type', $election->getMorphClass())
                ->where('subject_id', $election->getKey())->where('status', ApprovalRequest::STATUS_PENDING)->latest('id')->first(),
        ]);
    }

    public function completeScrutiny(Request $request, Election $election, ElectionLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->completeScrutiny($election, $request->user());
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.candidates', $election)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.candidates', $election)->with('status', __('candidates.scrutiny_completed'));
    }

    /**
     * Ask for publication of the final list: a second person approves.
     */
    public function publish(Request $request, Election $election, ApprovalService $approvals): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'order' => ['array', 'max:200'],
            'order.*' => ['array', 'max:1000'],
            'order.*.*' => ['nullable', 'integer', 'between:1,65535'],
        ], [], ['reason' => __('approvals.reason'), 'order.*.*' => __('candidates.place')]);

        try {
            $approval = $approvals->submit(PublishFinalCandidatesAction::KEY, $election, ['order' => $this->order((array) ($data['order'] ?? []))], $data['reason'], $request->user());
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.elections.candidates', $election)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.elections.candidates', $election)->with('status', __($approval === null ? 'candidates.published' : 'candidates.publish_requested'));
    }

    /**
     * post id => [candidate id => place] as [post, candidates in order]. Used
     * only if the election's rule is "manual"; a place given twice or left out
     * makes the order incomplete.
     *
     * @param  array<int|string, array<int|string, mixed>>  $places
     * @return list<array{post: int, candidates: list<int>}>
     */
    private function order(array $places): array
    {
        $order = [];
        foreach ($places as $post => $candidates) {
            $given = array_filter($candidates, fn (mixed $place): bool => $place !== null);
            if (count(array_unique(array_map('intval', $given))) !== count($candidates)) {
                throw new AdminActionDenied('candidates.errors.order_incomplete');
            }
            asort($given, SORT_NUMERIC);
            $order[] = ['post' => (int) $post, 'candidates' => array_map('intval', array_keys($given))];
        }

        return $order;
    }
}
