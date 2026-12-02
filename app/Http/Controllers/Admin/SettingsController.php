<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Approvals\ApprovalActions;
use App\Support\Organization;
use Illuminate\Contracts\View\View;

/**
 * Settings module skeleton (Super Admin — settings.manage). Editable
 * settings are added with the modules that own them; this page shows the
 * current technical values (read-only) for review.
 */
class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'settings' => [
                'organization' => Organization::name(),
                'display_timezone' => (string) config('eams.display_timezone'),
                'otp_ttl' => (int) config('otp.ttl_minutes'),
                'otp_attempts' => (int) config('otp.max_attempts'),
                'otp_cooldown' => (int) config('otp.resend_cooldown_seconds'),
                'otp_channels' => implode(', ', (array) config('otp.channels')),
                'login_lockout' => (int) config('eams.login.lockout_threshold').' / '.(int) config('eams.login.lockout_minutes'),
            ],
            'approvals' => array_combine(ApprovalActions::keys(), array_map(fn (string $key): string => match (true) {
                config("approvals.actions.{$key}.available") !== true => 'unavailable',
                ApprovalActions::requiresSecondPerson($key) => 'on',
                default => 'off',
            }, ApprovalActions::keys())),
            'approvalHours' => config('approvals.expires_after_hours'),
        ]);
    }
}
