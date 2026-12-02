<?php

namespace App\Services\Membership;

use App\Exports\MembersExport;
use App\Models\FileUpload;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use App\Services\Files\PrivateFileStore;
use App\Support\Members\MemberDirectory;
use App\Support\Organization;
use App\Support\Pdf\PdfRenderer;
use App\Support\Pdf\PdfText;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Member list export (SRS §5 "PDF / Excel Export"; members.export). Every
 * export is audited. Large exports run on the queue into a private file that
 * only the requesting administrator can download, deleted after a day.
 */
final class MemberExportService
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    public const PURPOSE = 'member_export';

    private const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'pdf' => 'application/pdf',
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly PdfRenderer $pdf) {}

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     */
    public function count(User $user, array $filters): int
    {
        return MemberDirectory::search($user, $filters)->count();
    }

    public function mustQueue(int $rows): bool
    {
        return $rows > (int) config('eams.member_export.sync_max_rows', 1000);
    }

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     *
     * @throws AdminActionDenied
     */
    public function assertPossible(User $user, string $format, array $filters): void
    {
        if ($format === 'pdf') {
            $this->pdfRows($user, $filters);
        }
    }

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     * @return string file bytes
     *
     * @throws AdminActionDenied
     */
    public function build(User $user, string $format, array $filters, string $locale): string
    {
        $bytes = match ($format) {
            'xlsx' => Excel::raw(new MembersExport($user, $filters, $locale), ExcelType::XLSX),
            'csv' => Excel::raw(new MembersExport($user, $filters, $locale), ExcelType::CSV),
            'pdf' => $this->pdf->render('pdf.members', [
                'organization' => Organization::name('en'),
                'headings' => array_map(fn (string $c) => __('members.export.columns.'.$c, [], 'en'), MembersExport::COLUMNS),
                'rows' => $this->pdfRows($user, $filters),
            ], 'a4', 'landscape'),
            default => throw new AdminActionDenied('members.export.errors.format'),
        };

        $this->audit->record('members', 'members.exported', null, new: [
            'format' => $format,
            'rows' => $this->count($user, $filters),
            'status_filter' => $filters['status'] ?? null,
            'search' => $filters['q'] ?? null,
        ], actor: $user);

        return $bytes;
    }

    /**
     * Keep a queued export as a private file of its owner.
     */
    public function store(User $user, string $format, string $bytes): FileUpload
    {
        $uuid = (string) Str::uuid();
        $path = self::PURPOSE.'/'.now()->format('Y/m').'/'.$uuid.'.'.$format;
        Storage::disk(PrivateFileStore::DISK)->put($path, $bytes);

        $upload = (new FileUpload)->forceFill([
            'uuid' => $uuid, 'disk' => PrivateFileStore::DISK, 'path' => $path,
            'original_name' => self::fileName($format), 'mime_type' => self::MIME[$format],
            'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'purpose' => self::PURPOSE, 'uploaded_by_user_id' => $user->getKey(),
        ]);
        $upload->save();

        return $upload;
    }

    public static function fileName(string $format): string
    {
        return 'members-'.now()->format('Ymd-His').'.'.$format;
    }

    public static function mime(string $format): string
    {
        return self::MIME[$format];
    }

    /**
     * C-08: refuse a PDF rather than print a list with names missing.
     *
     * @param  array{q?: ?string, status?: ?string}  $filters
     * @return list<list<string>>
     *
     * @throws AdminActionDenied
     */
    private function pdfRows(User $user, array $filters): array
    {
        $export = new MembersExport($user, $filters, 'en');
        $max = (int) config('eams.member_export.pdf_max_rows', 500);

        if ($this->count($user, $filters) > $max) {
            throw new AdminActionDenied('members.export.errors.pdf_too_long');
        }

        $rows = $export->query()->get()->map(fn ($member) => $export->map($member))->all();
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
