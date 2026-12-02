<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignElectionOfficerRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\AdminAssignment;
use App\Models\Election;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Assign / revoke Election Officers for an election (elections.assign_officers).
 */
class ElectionOfficerController extends Controller
{
    public function store(AssignElectionOfficerRequest $request, Election $election, AssignmentService $assignments): RedirectResponse
    {
        $officer = User::query()->findOrFail($request->validated('user_id'));

        try {
            $assignments->assignElectionOfficer($election, $officer, $request->user(), $request->validated('notes'));
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('status', __('admin.officers.assigned'));
    }

    public function destroy(ReasonRequest $request, Election $election, AdminAssignment $assignment, AssignmentService $assignments): RedirectResponse
    {
        Gate::authorize('assignOfficers', $election);

        if ($assignment->election_id !== $election->getKey() || $assignment->assignment_type !== AdminAssignment::TYPE_ELECTION_OFFICER) {
            abort(404);
        }

        $assignments->revoke($assignment, $request->user(), $request->validated('reason'));

        return back()->with('status', __('admin.officers.revoked'));
    }
}
