<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Website notifications of the signed-in member (SRS §6, §13). Only a fixed,
 * translated label per event is shown — never the stored data itself.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('member.notifications.index', [
            'notifications' => $this->user($request)->notifications()->paginate(20),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $this->user($request)->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('member.notifications.all_read'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
