<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Approvals\ApprovalActions;
use App\Services\Approvals\ApprovalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Two-person approval queue (SRS §14). Route middleware checks the policy;
 * the service checks everything again when a decision is made.
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalService $approvals, private readonly ApprovalActions $actions) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate(['status' => ['nullable', 'string', Rule::in(ApprovalRequest::statuses())]]);

        return view('admin.approvals.index', [
            'requests' => $this->approvals->visibleTo($user)
                ->when(filled($filters['status'] ?? null), fn ($query) => $query->where('status', $filters['status']))
                ->with(['election', 'requestedBy', 'decidedBy'])
                ->orderByRaw('status = ? desc', [ApprovalRequest::STATUS_PENDING])->latest('id')
                ->paginate(25)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function show(ApprovalRequest $approval): View
    {
        $approval->load(['election', 'requestedBy', 'decidedBy', 'subject']);
        $handler = $this->actions->has($approval->action_key) ? $this->actions->get($approval->action_key) : null;
        $fits = $handler !== null && $approval->subject !== null && $handler->subjectClass() === $approval->subject::class;
        $pending = $approval->status === ApprovalRequest::STATUS_PENDING;

        return view('admin.approvals.show', [
            'approval' => $approval,
            'subjectLabel' => $fits ? $handler->label($approval->subject) : null,
            'changes' => $handler?->changes((array) ($approval->payload['before'] ?? []), (array) ($approval->payload['proposed'] ?? [])),
            'pending' => $pending,
            'stale' => $pending && $this->approvals->isStale($approval, $approval->subject),
            'overdue' => $pending && $approval->isOverdue(),
        ]);
    }

    public function approve(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        return $this->decide($request, $approval, fn (User $user, string $comment) => $this->approvals->approve($approval, $user, $comment), 'approvals.approved');
    }

    public function reject(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        return $this->decide($request, $approval, fn (User $user, string $comment) => $this->approvals->reject($approval, $user, $comment), 'approvals.rejected');
    }

    /**
     * @param  callable(User, string): void  $decision
     */
    private function decide(Request $request, ApprovalRequest $approval, callable $decision, string $success): RedirectResponse
    {
        // A maker's own attempt goes to the service, which refuses and audits it.
        if ($approval->requested_by_user_id !== $request->user()->getKey()) {
            Gate::authorize('decide', $approval);
        }

        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']], [], ['comment' => __('approvals.comment')]);

        try {
            $decision($request->user(), $data['comment']);
        } catch (AdminActionDenied $e) {
            return redirect()->route('admin.approvals.show', $approval)->withInput()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.approvals.show', $approval)->with('status', __($success));
    }
}
