<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\ApplicationDocumentRequest;
use App\Models\MemberDocument;
use App\Models\User;
use App\Services\Files\PrivateFileStore;
use App\Services\Files\UploadRejected;
use App\Services\Membership\ApplicationDenied;
use App\Services\Membership\MembershipApplicationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Document step (SRS §4.1 fields 14–15) and the applicant's own access to
 * their files. Files live on the private disk and are streamed only here
 * (owner) and in the admin panel (verifiers).
 */
class ApplicationDocumentController extends Controller
{
    public function __construct(private readonly MembershipApplicationService $applications) {}

    public function index(Request $request): View|RedirectResponse
    {
        $member = MembershipApplicationService::forUser($this->user($request));
        if ($member === null) {
            return redirect()->route('member.application.show');
        }
        if (! $member->isDraft()) {
            return redirect()->route('member.application.show')->with('error', __('membership.application.errors.not_editable'));
        }

        return view('member.application.documents', [
            'member' => $member,
            'documents' => [
                MemberDocument::TYPE_PROFILE_PHOTO => $member->currentDocument(MemberDocument::TYPE_PROFILE_PHOTO)?->load('fileUpload'),
                MemberDocument::TYPE_IDENTITY_PROOF => $member->currentDocument(MemberDocument::TYPE_IDENTITY_PROOF)?->load('fileUpload'),
            ],
            'limits' => (array) config('eams.uploads'),
        ]);
    }

    public function store(ApplicationDocumentRequest $request, string $type): RedirectResponse
    {
        $user = $this->user($request);
        $member = MembershipApplicationService::forUser($user);
        if ($member === null) {
            return redirect()->route('member.application.show');
        }

        try {
            $this->applications->storeDocument($member, $type, $request->file('document'), $user);
        } catch (UploadRejected $e) {
            return redirect()->route('member.application.documents')->withErrors(['document_'.$type => $e->userMessage()]);
        } catch (ApplicationDenied $e) {
            return redirect()->route('member.application.show')->with('error', $e->userMessage());
        }

        return redirect()->route('member.application.documents')->with('status', __('membership.upload.saved'));
    }

    /**
     * Stream one of the applicant's own documents.
     */
    public function show(Request $request, MemberDocument $document, PrivateFileStore $files): StreamedResponse
    {
        $member = $document->member;
        abort_unless($member !== null && Gate::forUser($this->user($request))->allows('viewDocuments', $member), 404);

        return $files->response($document->fileUpload()->firstOrFail());
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user('web');

        return $user;
    }
}
