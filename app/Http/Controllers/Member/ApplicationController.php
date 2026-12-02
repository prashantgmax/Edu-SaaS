<?php

namespace App\Http\Controllers\Member;

use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\ApplicationPersonalRequest;
use App\Http\Requests\Member\ApplicationPlanRequest;
use App\Models\Location;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MembershipPlan;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Membership\ApplicationChecklist;
use App\Services\Membership\ApplicationDenied;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationPayment;
use App\Services\Payments\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The membership application in the member area (SRS §4.1–§4.2):
 * overview → personal information → documents → plan → review → submit.
 */
class ApplicationController extends Controller
{
    public function __construct(
        private readonly MembershipApplicationService $applications,
        private readonly ApplicationChecklist $checklist,
    ) {}

    public function show(Request $request): View
    {
        $member = MembershipApplicationService::forUser($this->user($request));

        return view('member.application.show', [
            'member' => $member,
            'membership' => $member?->memberships()->latest('id')->first(),
            'rejectionReason' => $member?->status === MembershipStatus::Rejected
                ? $member->statusHistory()->where('to_status', MembershipStatus::Rejected)->latest('id')->value('reason') : null,
            'missing' => $member?->isDraft() ? $this->checklist->missingFields($member) : [],
            'blockers' => $member?->isDraft() ? $this->checklist->blockers($member) : [],
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        try {
            $this->applications->start($this->user($request));
        } catch (ApplicationDenied $e) {
            return redirect()->route('member.application.show')->with('error', $e->userMessage());
        }

        return redirect()->route('member.application.personal');
    }

    public function editPersonal(Request $request): View|RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        $pin = $member->address?->pin_code;

        return view('member.application.personal', [
            'member' => $member,
            'user' => $this->user($request),
            'options' => [
                'gender' => MasterOption::optionsFor(MasterOption::TYPE_GENDER, $member->gender_option_id),
                'education_qualification' => MasterOption::optionsFor(MasterOption::TYPE_EDUCATION_QUALIFICATION, $member->education_qualification_option_id),
                'profession' => MasterOption::optionsFor(MasterOption::TYPE_PROFESSION, $member->profession_option_id),
                'designation' => MasterOption::optionsFor(MasterOption::TYPE_DESIGNATION, $member->designation_option_id),
            ],
            'pinMatches' => $pin ? Location::lookupPin($pin) : collect(),
        ]);
    }

    public function updatePersonal(ApplicationPersonalRequest $request): RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        try {
            $this->applications->savePersonal($member, $request->validated());
        } catch (ApplicationDenied $e) {
            return redirect()->route('member.application.show')->with('error', $e->userMessage());
        }

        return $request->input('next') === '1'
            ? redirect()->route('member.application.documents')->with('status', __('membership.application.saved'))
            : redirect()->route('member.application.personal')->with('status', __('membership.application.saved'));
    }

    public function editPlan(Request $request): View|RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        return view('member.application.plan', [
            'member' => $member,
            'plans' => MembershipPlan::query()->selectable()->get(),
            'locked' => RegistrationPayment::locksPlan($member),
        ]);
    }

    public function updatePlan(ApplicationPlanRequest $request): RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        try {
            $this->applications->choosePlan($member, MembershipPlan::query()->findOrFail((int) $request->validated('membership_plan_id')));
        } catch (ApplicationDenied $e) {
            return redirect()->route('member.application.plan')->with('error', $e->userMessage());
        }

        return redirect()->route('member.application.review')->with('status', __('membership.application.saved'));
    }

    public function review(Request $request): View|RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        $member->load(['gender', 'educationQualification', 'profession', 'designation', 'membershipPlan', 'address']);
        $pin = $member->address?->pin_code;
        $blockers = $this->checklist->blockers($member);
        $payments = app(PaymentService::class);

        return view('member.application.review', [
            'paymentsAvailable' => $payments->isAvailable(),
            'openPayment' => $payments->openTransactionFor($member, PaymentTransaction::PURPOSE_REGISTRATION_FEE),
            'onlyPaymentLeft' => array_diff($blockers, ['membership.checklist.payment_required', 'membership.checklist.payment_pending']) === [],
            'member' => $member,
            'user' => $this->user($request),
            'photo' => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->load('fileUpload'),
            'identity' => $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)?->load('fileUpload'),
            'pinMatches' => $pin ? Location::lookupPin($pin) : collect(),
            'payment' => RegistrationPayment::status($member),
            'blockers' => $blockers,
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $member = $this->draft($request);
        if ($member instanceof RedirectResponse) {
            return $member;
        }

        try {
            $member = $this->applications->submit($member, $this->user($request));
        } catch (ApplicationDenied $e) {
            return redirect()->route('member.application.review')
                ->with('error', $e->userMessage())
                ->with('blockers', $e->details);
        }

        return redirect()->route('member.application.show')
            ->with('status', __('membership.application.submitted', ['reference' => $member->registration_reference]));
    }

    /**
     * The user's Draft, or a redirect when there is none / it is no longer editable.
     */
    private function draft(Request $request): Member|RedirectResponse
    {
        $member = MembershipApplicationService::forUser($this->user($request));

        if ($member === null) {
            return redirect()->route('member.application.show');
        }

        if (! $member->isDraft()) {
            return redirect()->route('member.application.show')->with('error', __('membership.application.errors.not_editable'));
        }

        return $member;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
