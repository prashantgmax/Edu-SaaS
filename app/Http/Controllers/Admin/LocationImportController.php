<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LocationImportRequest;
use App\Services\ReferenceData\LocationImporter;
use App\Services\ReferenceData\LocationImportFailed;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Location Master bulk import (CSV; locations.manage). Larger files go
 * through `php artisan eams:import-locations`.
 */
class LocationImportController extends Controller
{
    public function create(): View
    {
        return view('admin.locations.import', [
            'columns' => LocationImporter::COLUMNS,
            'required' => LocationImporter::REQUIRED_COLUMNS,
            'maxRows' => (int) config('eams.location_import.max_rows_web'),
            'maxKb' => (int) config('eams.location_import.max_file_kb'),
        ]);
    }

    public function store(LocationImportRequest $request, LocationImporter $importer): RedirectResponse
    {
        $file = $request->file('file');

        try {
            $result = $importer->import(
                (string) $file->getRealPath(),
                $request->user(),
                (int) config('eams.location_import.max_rows_web'),
                $request->boolean('dry_run'),
                (string) $file->getClientOriginalName(),
            );
        } catch (LocationImportFailed $e) {
            return redirect()->route('admin.locations.import')
                ->with('error', __('admin.locations.import.rejected', ['count' => $e->totalErrors]))
                ->with('import_errors', $e->errors);
        }

        return redirect()->route('admin.locations.import')
            ->with('status', __($result->dryRun ? 'admin.locations.import.checked' : 'admin.locations.import.done'))
            ->with('import_result', $result->toArray());
    }

    public function template(): Response
    {
        return response(LocationImporter::templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="location-master-template.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
