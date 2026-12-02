<?php

namespace App\Http\Controllers\Admin;

use App\Exports\MemberImportTemplate;
use App\Http\Controllers\Controller;
use App\Jobs\ImportMembers;
use App\Models\AdminActivityLog;
use App\Models\FileUpload;
use App\Services\Membership\MemberImporter;
use App\Services\Membership\MemberImportFailed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bulk Excel import (members.import): upload → check (dry run) → confirm.
 */
class MemberImportController extends Controller
{
    public function __construct(private readonly MemberImporter $importer) {}

    public function create(): View
    {
        return view('admin.members.import', [
            'columns' => MemberImporter::COLUMNS,
            'preview' => null,
            'upload' => null,
            'log' => AdminActivityLog::query()->whereIn('action', ['members.imported', 'members.import_refused'])->latest('id')->limit(10)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(
            ['file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('eams.member_import.max_file_kb', 5120)]],
            [],
            ['file' => __('members.import.file')],
        );

        try {
            $upload = $this->importer->receive($request->file('file'), $request->user());
        } catch (MemberImportFailed $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.members.import.preview', $upload->uuid);
    }

    /**
     * Dry run: nothing is written.
     */
    public function preview(Request $request, string $uuid): View|RedirectResponse
    {
        $upload = $this->own($request, $uuid);

        try {
            $preview = $this->importer->check($upload);
        } catch (MemberImportFailed $e) {
            $this->importer->discard($upload);

            return redirect()->route('admin.members.import.create')->with('error', $e->getMessage());
        }

        return view('admin.members.import', ['columns' => MemberImporter::COLUMNS, 'preview' => $preview, 'upload' => $upload, 'log' => collect()]);
    }

    public function confirm(Request $request, string $uuid): RedirectResponse
    {
        $upload = $this->own($request, $uuid);
        abort_unless($this->importer->confirm($upload), 404);
        ImportMembers::dispatch($upload->getKey(), $request->user()->getKey());

        return redirect()->route('admin.members.import.create')->with('status', __('members.import.started'));
    }

    public function discard(Request $request, string $uuid): RedirectResponse
    {
        $this->importer->discard($this->own($request, $uuid));

        return redirect()->route('admin.members.import.create')->with('status', __('members.import.discarded'));
    }

    public function template(): Response
    {
        return Excel::download(new MemberImportTemplate, 'member-import-template.xlsx', ExcelType::XLSX);
    }

    /**
     * Only the administrator who uploaded the file can see or confirm it.
     */
    private function own(Request $request, string $uuid): FileUpload
    {
        return FileUpload::query()->where('purpose', MemberImporter::PURPOSE)->where('uuid', $uuid)
            ->where('uploaded_by_user_id', $request->user()->getKey())->firstOrFail();
    }
}
