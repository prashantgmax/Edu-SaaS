<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CorrectProfileRequest;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\CardService;
use App\Services\Membership\MemberManagementService;
use App\Services\Membership\MemberProfileWriter;
use App\Support\Members\MemberDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Member search, profile, suspend / reactivate, correction (SRS §5; roadmap
 * Phase 10). Route middleware checks MemberPolicy for every action.
 */
class MemberController extends Controller
{
    public function __construct(private readonly MemberManagementService $members) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = self::filters($request);

        return view('admin.members.index', [
            'members' => MemberDirectory::search($user, $filters)->with('user')->orderByDesc('id')->paginate(25)->withQueryString(),
            'filters' => $filters,
            'statuses' => MemberDirectory::statuses(),
        ]);
    }

    /**
     * C-05: general search and status only. Searching needs members.search.
     *
     * @return array{q?: ?string, status?: ?string}
     */
    public static function filters(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::in(array_map(fn (MembershipStatus $s) => $s->value, MemberDirectory::statuses()))],
        ]);

        abort_if(filled($filters['q'] ?? null) && ! $request->user()->can('members.search'), 403);

        return $filters;
    }

    public function show(Request $request, Member $member): View
    {
        abort_if($member->isDraft(), 404);
        $member->load(['user', 'gender', 'educationQualification', 'profession', 'designation', 'membershipPlan', 'address.location.parent.parent', 'memberships']);

        $periods = $member->memberships->modelKeys();

        return view('admin.members.show', [
            'member' => $member,
            'card' => CardService::current($member),
            'history' => $member->statusHistory()->with('changedBy')->orderBy('id')->get(),
            'payments' => $request->user()->can('payments.view') ? PaymentTransaction::query()->with('receipt')
                ->where(fn ($q) => $q->where(fn ($m) => $m->where('payable_type', $member->getMorphClass())->where('payable_id', $member->getKey()))
                    ->orWhere(fn ($m) => $m->where('payable_type', 'member_membership')->whereIn('payable_id', $periods)))
                ->orderByDesc('id')->get() : null,
        ]);
    }

    public function edit(Member $member, MemberProfileWriter $profile): View|RedirectResponse
    {
        if (in_array($member->status, [MembershipStatus::Draft, MembershipStatus::Rejected], true)) {
            return redirect()->route('admin.members.index')->with('error', __('members.errors.not_correctable'));
        }

        return view('admin.members.edit', [
            'member' => $member,
            'values' => $profile->read($member),
            'options' => [
                'gender_option_id' => MasterOption::optionsFor(MasterOption::TYPE_GENDER, $member->gender_option_id),
                'education_qualification_option_id' => MasterOption::optionsFor(MasterOption::TYPE_EDUCATION_QUALIFICATION, $member->education_qualification_option_id),
                'profession_option_id' => MasterOption::optionsFor(MasterOption::TYPE_PROFESSION, $member->profession_option_id),
                'designation_option_id' => MasterOption::optionsFor(MasterOption::TYPE_DESIGNATION, $member->designation_option_id),
            ],
        ]);
    }

    public function update(CorrectProfileRequest $request, Member $member): RedirectResponse
    {
        $data = $request->validated();
        $reason = (string) $data['reason'];
        unset($data['reason']);

        return $this->attempt($member, function () use ($member, $data, $reason, $request): string {
            return $this->members->correct($member, $data, $reason, $request->user()) === [] ? 'members.unchanged' : 'members.corrected';
        });
    }

    public function suspend(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [], ['reason' => __('members.reason')]);

        return $this->attempt($member, function () use ($member, $data, $request): string {
            $this->members->suspend($member, $data['reason'], $request->user());

            return 'members.suspended';
        });
    }

    public function reactivate(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']], [], ['reason' => __('members.reason')]);

        return $this->attempt($member, function () use ($member, $data, $request): string {
            $this->members->reactivate($member, $data['reason'] ?? null, $request->user());

            return 'members.reactivated';
        });
    }

    /**
     * @param  callable(): string  $action  returns the success message key
     */
    private function attempt(Member $member, callable $action): RedirectResponse
    {
        try {
            $key = $action();
        } catch (AdminActionDenied $e) {
            return back()->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.members.show', $member)->with('status', __($key));
    }
}
