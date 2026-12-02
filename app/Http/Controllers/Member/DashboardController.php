<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Support\Elections\MemberElections;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Member dashboard: membership status and the SRS §6 items (MemberMenu).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user('web');

        $application = MembershipApplicationService::forUser($user);

        return view('member.dashboard', [
            'user' => $user,
            'application' => $application,
            'toVote' => $application === null ? collect() : MemberElections::toVote($application),
        ]);
    }
}
