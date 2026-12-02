<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Admin\AdminActionDenied;
use App\Services\Membership\CardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Regenerate / revoke a membership card (cards.generate / cards.revoke, plus
 * access to the member — route middleware).
 */
class MemberCardController extends Controller
{
    public function __construct(private readonly CardService $cards) {}

    public function regenerate(Request $request, Member $member): RedirectResponse
    {
        try {
            $this->cards->regenerate($member, $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('status', __('cards.admin.regenerated'));
    }

    public function revoke(Request $request, Member $member): RedirectResponse
    {
        $data = $request->validate(['revoke_reason' => ['required', 'string', 'max:1000']], [], ['revoke_reason' => __('cards.admin.reason')]);

        try {
            $this->cards->revoke($member, $data['revoke_reason'], $request->user());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return back()->with('status', __('cards.admin.revoked'));
    }
}
