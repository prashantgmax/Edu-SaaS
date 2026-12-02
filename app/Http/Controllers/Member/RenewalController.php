<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RenewalService;
use App\Services\Payments\PaymentDenied;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Membership renewal by the member (SRS §6 "Renewal", §7).
 */
class RenewalController extends Controller
{
    public function __construct(private readonly RenewalService $renewals, private readonly PaymentService $payments) {}

    public function show(Request $request): View|RedirectResponse
    {
        $member = $this->member($request);
        $period = $member === null ? null : $this->renewals->currentPeriod($member);
        if ($member === null || $period === null) {
            return redirect()->route('member.application.show')->with('error', __('members.renewal.states.not_member'));
        }

        return view('member.renewal.show', [
            'member' => $member,
            'period' => $period,
            'plan' => $period->membershipPlan,
            'state' => $this->renewals->state($member, $period),
            'feeDue' => $period->membershipPlan->requiresPayment(MembershipPlan::PURPOSE_RENEWAL),
            'paymentsAvailable' => $this->payments->isAvailable(),
            'openPayment' => $this->payments->openTransactionFor($period, PaymentTransaction::PURPOSE_RENEWAL_FEE),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        if ($member === null) {
            return redirect()->route('member.application.show');
        }

        try {
            $period = $this->renewals->currentPeriod($member);
            if ($period !== null && $period->membershipPlan->requiresPayment(MembershipPlan::PURPOSE_RENEWAL)) {
                return redirect()->route('member.payments.checkout', $this->payments->startRenewalPayment($member, $this->user($request)));
            }

            $this->renewals->renewFree($member, $this->user($request));
        } catch (PaymentDenied|AdminActionDenied $e) {
            return redirect()->route('member.renewal.show')->with('error', $e->userMessage());
        }

        return redirect()->route('member.renewal.show')->with('status', __('members.renewal.done'));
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
