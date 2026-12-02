<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminUserRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Admin\AdminUserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Administrator accounts (Super Admin only — permission admins.manage).
 * Member accounts are not managed here.
 */
class AdminUserController extends Controller
{
    public function __construct(private readonly AdminUserService $admins) {}

    public function index(): View
    {
        $users = User::query()
            ->with('role')
            ->whereIn('role_id', Role::query()->where('is_admin_role', true)->select('id'))
            ->orderBy('name')
            ->paginate(25);

        return view('admin.users.index', ['users' => $users]);
    }

    public function create(): View
    {
        return view('admin.users.form', ['target' => null, 'roles' => $this->adminRoles()]);
    }

    public function store(AdminUserRequest $request): RedirectResponse
    {
        $this->admins->create($request->validated(), $request->user());

        return redirect()->route('admin.users.index')->with('status', __('admin.users.created'));
    }

    public function edit(User $user): View|RedirectResponse
    {
        if (! $user->isAdministrator()) {
            abort(404);
        }

        return view('admin.users.form', ['target' => $user, 'roles' => $this->adminRoles()]);
    }

    public function update(AdminUserRequest $request, User $user): RedirectResponse
    {
        return $this->attempt(fn () => $this->admins->update($user, $request->validated(), $request->user()), 'admin.users.updated');
    }

    public function deactivate(ReasonRequest $request, User $user): RedirectResponse
    {
        return $this->attempt(fn () => $this->admins->deactivate($user, $request->user(), $request->validated('reason')), 'admin.users.deactivated');
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        return $this->attempt(fn () => $this->admins->reactivate($user, $request->user()), 'admin.users.reactivated');
    }

    public function resetMfa(Request $request, User $user): RedirectResponse
    {
        return $this->attempt(fn () => $this->admins->resetMfa($user, $request->user()), 'admin.users.mfa_reset');
    }

    private function attempt(callable $action, string $successKey): RedirectResponse
    {
        try {
            $action();
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.users.index')->with('status', __($successKey));
    }

    /**
     * @return \Illuminate\Support\Collection<int, Role>
     */
    private function adminRoles()
    {
        return Role::query()->where('is_admin_role', true)->orderBy('id')->get();
    }
}
