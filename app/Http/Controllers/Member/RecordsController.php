<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PaymentReceipt;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Nominations\NominationService;
use App\Support\Elections\MemberElections;
use App\Support\Elections\VoterLists;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Read-only dashboard lists (SRS §6). Every query is limited to the signed-in
 * member; no id comes from the URL. Results and tickets are completed by
 * Phases 19 and 22; casting a vote is VotingController.
 */
class RecordsController extends Controller
{
    public function membership(Request $request): View
    {
        $member = $this->member($request);

        return view('member.membership.show', [
            'member' => $member,
            'periods' => $member?->memberships()->orderByDesc('id')->get() ?? collect(),
        ]);
    }

    public function receipts(Request $request): View
    {
        return view('member.receipts.index', [
            'receipts' => PaymentReceipt::query()
                ->whereHas('paymentTransaction', fn ($payment) => $payment->where('user_id', $this->user($request)->getKey()))
                ->with('paymentTransaction')->latest('id')->paginate(20),
        ]);
    }

    public function elections(Request $request, NominationService $nominations): View
    {
        $member = $this->member($request);
        $elections = MemberElections::available()->with('positions.position')->paginate(20);

        return view('member.elections.index', [
            'elections' => $elections,
            'mayNominateFor' => $member === null ? [] : $nominations->eligibleElections($member)->pluck('id')->all(),
            'toVote' => $member === null ? [] : MemberElections::toVote($member)->pluck('id')->all(),
            // The member's own entry, from publication on (BD-21).
            'ownVoterStatus' => $member === null || $member->membership_id === null ? null : VoterLists::ownStatus($member, $elections->items()),
        ]);
    }

    /**
     * Voted / not voted per contest — never the choice (SRS §11.2).
     */
    public function voting(Request $request): View
    {
        $member = $this->member($request);

        return view('member.voting.index', [
            'contests' => $member === null ? collect() : MemberElections::voting($member),
            'toVote' => $member === null ? collect() : MemberElections::toVote($member),
        ]);
    }

    public function results(): View
    {
        return view('member.results.index', ['elections' => MemberElections::withPublishedResult()->paginate(20)]);
    }

    public function support(Request $request): View
    {
        return view('member.support.index', [
            'tickets' => SupportTicket::query()->where('user_id', $this->user($request)->getKey())->with('category')->latest('id')->paginate(20),
        ]);
    }

    private function member(Request $request): ?Member
    {
        return MembershipApplicationService::forUser($this->user($request));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
