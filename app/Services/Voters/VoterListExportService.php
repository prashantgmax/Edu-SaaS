<?php

namespace App\Services\Voters;

use App\Exports\VoterListExport;
use App\Models\FileUpload;
use App\Models\User;
use App\Models\VoterListVersion;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Services\Files\PrivateFileStore;
use App\Support\DateTimeDisplay;
use App\Support\Organization;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfText;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Voter list export (SRS §10 "PDF / Excel Export"; voters.export). Every
 * export is audited. Large ones run on the queue into a private file only the
 * requesting administrator can download, deleted after a day.
 */
final class VoterListExportService
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    public const PURPOSE = 'voter_list_export';

    private const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'pdf' => 'application/pdf',
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly PdfRenderer $pdf) {}

    public function count(VoterListVersion $version, string $scope): int
    {
        return match ($scope) {
            'eligible' => $version->eligible_count,
            'excluded' => $version->excluded_count,
            default => $version->eligible_count + $version->excluded_count,
        };
    }

    public function mustQueue(VoterListVersion $version, string $scope): bool
    {
        return $this->count($version, $scope) > (int) config('elections.voter_list.export_sync_max_rows', 1000);
    }

    /**
     * @throws AdminActionDenied
     */
    public function assertPossible(VoterListVersion $version, string $format, string $scope): void
    {
        if ($format === 'pdf') {
            $this->pdfRows($version, $scope);
        }
    }

    /**
     * @return string file bytes
     *
     * @throws AdminActionDenied
     */
    public function build(VoterListVersion $version, User $user, string $format, string $scope, string $locale): string
    {
        $bytes = match ($format) {
            'xlsx' => Excel::raw(new VoterListExport($version, $scope, $locale), ExcelType::XLSX),
            'csv' => Excel::raw(new VoterListExport($version, $scope, $locale), ExcelType::CSV),
            'pdf' => $this->pdf->render('pdf.voter-list', $this->pdfData($version, $scope), 'a4', 'portrait'),
            default => throw new AdminActionDenied('members.export.errors.format'),
        };

        $this->audit->record('voters', 'voter_list.exported', $version,
            new: ['version' => $version->version_number, 'format' => $format, 'scope' => $scope, 'rows' => $this->count($version, $scope)],
            electionId: $version->election_id, actor: $user);

        return $bytes;
    }

    public function store(VoterListVersion $version, User $user, string $format, string $scope, string $bytes): FileUpload
    {
        $uuid = (string) Str::uuid();
        $path = self::PURPOSE.'/'.now()->format('Y/m').'/'.$uuid.'.'.$format;
        Storage::disk(PrivateFileStore::DISK)->put($path, $bytes);

        $upload = (new FileUpload)->forceFill([
            'uuid' => $uuid, 'disk' => PrivateFileStore::DISK, 'path' => $path,
            'original_name' => self::fileName($version, $format, $scope), 'mime_type' => self::MIME[$format],
            'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'purpose' => self::PURPOSE, 'uploaded_by_user_id' => $user->getKey(),
            'metadata' => ['voter_list_version_id' => $version->getKey()],
        ]);
        $upload->save();

        return $upload;
    }

    public static function fileName(VoterListVersion $version, string $format, string $scope): string
    {
        return sprintf('voter-list-%s-v%d-%s.%s', strtolower((string) $version->election?->code), $version->version_number, $scope, $format);
    }

    public static function mime(string $format): string
    {
        return self::MIME[$format];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AdminActionDenied
     */
    private function pdfData(VoterListVersion $version, string $scope): array
    {
        $election = $version->election()->firstOrFail();
        if (! PdfText::printable((string) $election->name_en)) {
            throw new AdminActionDenied('members.export.errors.pdf_hindi');
        }

        return [
            'organization' => Organization::name('en'),
            'election' => $election->name_en.' ('.$election->code.')',
            'version' => $version,
            'scope' => __('voters.export.scopes.'.$scope, [], 'en'),
            'status' => __('voters.statuses.'.$version->status, [], 'en'),
            'frozenAt' => $version->frozen_at === null ? null : DateTimeDisplay::format($version->frozen_at),
            'headings' => (new VoterListExport($version, $scope, 'en'))->headings(),
            'rows' => $this->pdfRows($version, $scope),
        ];
    }

    /**
     * C-08: refuse a PDF rather than print a list with names missing.
     *
     * @return list<list<string>>
     *
     * @throws AdminActionDenied
     */
    private function pdfRows(VoterListVersion $version, string $scope): array
    {
        if ($this->count($version, $scope) > (int) config('elections.voter_list.pdf_max_rows', 1000)) {
            throw new AdminActionDenied('members.export.errors.pdf_too_long');
        }

        $export = new VoterListExport($version, $scope, 'en');
        $rows = $export->query()->get()->map(fn ($entry): array => $export->map($entry))->all();
        foreach ($rows as $row) {
            foreach ($row as $text) {
                if ($text !== '' && ! PdfText::printable($text)) {
                    throw new AdminActionDenied('members.export.errors.pdf_hindi');
                }
            }
        }

        return $rows;
    }
}
