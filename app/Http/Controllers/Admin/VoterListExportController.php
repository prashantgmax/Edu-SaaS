<?php

namespace App\Http\Controllers\Admin;

use App\Exports\VoterListExport;
use App\Http\Controllers\Controller;
use App\Jobs\ExportVoterList;
use App\Models\Election;
use App\Models\FileUpload;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Files\PrivateFileStore;
use App\Services\Voters\VoterListExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Voter list export (voters.export + assignment, via route middleware).
 */
class VoterListExportController extends Controller
{
    public function __construct(private readonly VoterListExportService $exports) {}

    public function store(Request $request, Election $election, VoterListVersion $version): Response|RedirectResponse
    {
        abort_unless((int) $version->election_id === $election->getKey(), 404);
        $data = $request->validate([
            'format' => ['required', Rule::in(VoterListExportService::FORMATS)],
            'scope' => ['required', Rule::in(VoterListExport::SCOPES)],
        ]);
        $version->load('election');
        $back = redirect()->route('admin.elections.voters.show', [$election, $version]);

        try {
            $this->exports->assertPossible($version, $data['format'], $data['scope']);

            if ($this->exports->mustQueue($version, $data['scope'])) {
                ExportVoterList::dispatch($version->getKey(), $request->user()->getKey(), $data['format'], $data['scope'], app()->getLocale());

                return $back->with('status', __('members.export.queued'));
            }

            $bytes = $this->exports->build($version, $request->user(), $data['format'], $data['scope'], app()->getLocale());
        } catch (AdminActionDenied $e) {
            return $back->with('error', $e->userMessage());
        }

        return response($bytes, 200, [
            'Content-Type' => VoterListExportService::mime($data['format']),
            'Content-Disposition' => 'attachment; filename="'.VoterListExportService::fileName($version, $data['format'], $data['scope']).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function download(Request $request, Election $election, VoterListVersion $version, string $uuid, PrivateFileStore $files): StreamedResponse
    {
        abort_unless((int) $version->election_id === $election->getKey(), 404);
        $upload = FileUpload::query()->where('purpose', VoterListExportService::PURPOSE)->where('uuid', $uuid)
            ->where('metadata->voter_list_version_id', $version->getKey())
            ->where('uploaded_by_user_id', $request->user()->getKey())->firstOrFail();

        return $files->response($upload, download: true);
    }
}
