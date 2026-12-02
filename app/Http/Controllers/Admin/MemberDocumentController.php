<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Services\Audit\AuditLogger;
use App\Services\Files\PrivateFileStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Authorized streaming of an applicant's profile photo / identity proof to
 * verifiers (Super Admin, or the Verification Officer assigned to the
 * application — MemberPolicy::viewDocuments). Every view is audited.
 * A Draft's documents are never shown to administrators.
 */
class MemberDocumentController extends Controller
{
    public function show(Request $request, Member $member, MemberDocument $document, PrivateFileStore $files, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('viewDocuments', $member);
        abort_unless($document->member_id === $member->getKey(), 404);

        $audit->record('members', 'member.document_viewed', $document,
            new: ['member_id' => $member->getKey(), 'document_type' => $document->document_type]);

        return $files->response($document->fileUpload()->firstOrFail());
    }
}
