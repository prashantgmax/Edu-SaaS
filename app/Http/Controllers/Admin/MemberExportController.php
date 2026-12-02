<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ExportMembers;
use App\Models\FileUpload;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Files\PrivateFileStore;
use App\Services\Membership\MemberExportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Member list export (members.export). The rows follow the list's search and
 * status filter and the administrator's own scope.
 */
class MemberExportController extends Controller
{
    public function __construct(private readonly MemberExportService $exports) {}

    public function index(Request $request): View
    {
        return view('admin.members.exports', [
            'files' => FileUpload::query()->where('purpose', MemberExportService::PURPOSE)
                ->where('uploaded_by_user_id', $request->user()->getKey())->latest('id')->get(),
        ]);
    }

    public function store(Request $request): Response|RedirectResponse
    {
        $format = (string) $request->validate(['format' => ['required', Rule::in(MemberExportService::FORMATS)]])['format'];
        $filters = MemberController::filters($request);
        /** @var User $user */
        $user = $request->user();

        try {
            $this->exports->assertPossible($user, $format, $filters);

            if ($this->exports->mustQueue($this->exports->count($user, $filters))) {
                ExportMembers::dispatch($user->getKey(), $format, $filters, app()->getLocale());

                return redirect()->route('admin.members.exports.index')->with('status', __('members.export.queued'));
            }

            $bytes = $this->exports->build($user, $format, $filters, app()->getLocale());
        } catch (AdminActionDenied $e) {
            return back()->with('error', $e->userMessage());
        }

        return response($bytes, 200, [
            'Content-Type' => MemberExportService::mime($format),
            'Content-Disposition' => 'attachment; filename="'.MemberExportService::fileName($format).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function download(Request $request, string $uuid, PrivateFileStore $files): StreamedResponse
    {
        $upload = FileUpload::query()->where('purpose', MemberExportService::PURPOSE)->where('uuid', $uuid)
            ->where('uploaded_by_user_id', $request->user()->getKey())->firstOrFail();

        return $files->response($upload, download: true);
    }
}
