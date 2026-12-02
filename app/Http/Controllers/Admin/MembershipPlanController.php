<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MembershipPlanRequest;
use App\Http\Requests\Admin\StatusRequest;
use App\Models\MembershipPlan;
use App\Services\Admin\AdminActionDenied;
use App\Services\ReferenceData\MembershipPlanService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Membership plans and fees (SRS §7; plans.manage).
 */
class MembershipPlanController extends Controller
{
    public function __construct(private readonly MembershipPlanService $plans) {}

    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => MembershipPlan::query()->withCount('members')->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => null]);
    }

    public function store(MembershipPlanRequest $request): RedirectResponse
    {
        $this->plans->create($request->validated(), $request->user());

        return redirect()->route('admin.plans.index')->with('status', __('admin.plans.created'));
    }

    public function edit(MembershipPlan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(MembershipPlanRequest $request, MembershipPlan $plan): RedirectResponse
    {
        $this->plans->update($plan, $request->validated(), $request->user());

        return redirect()->route('admin.plans.index')->with('status', __('admin.plans.updated'));
    }

    public function status(StatusRequest $request, MembershipPlan $plan): RedirectResponse
    {
        $active = $request->boolean('active');
        $this->plans->setActive($plan, $active, $request->user());

        return redirect()->route('admin.plans.index')->with('status', __($active ? 'admin.plans.activated' : 'admin.plans.deactivated'));
    }

    public function destroy(Request $request, MembershipPlan $plan): RedirectResponse
    {
        try {
            $this->plans->delete($plan, $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.plans.index')->with('status', __('admin.plans.deleted'));
    }
}
