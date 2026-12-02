<?php

namespace App\Services\Membership;

use App\Models\FileUpload;
use App\Models\Location;
use App\Models\MasterOption;
use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Rules\PersonName;
use App\Rules\SafeLabel;
use App\Services\Audit\AuditLogger;
use App\Services\Files\PrivateFileStore;
use App\Support\PhoneNumber;
use App\Support\RegistrationReference;
use App\Support\Spreadsheet\LimitedReadFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;
use ZipArchive;

/**
 * Bulk Excel import of members (SRS §5; members.import).
 *
 * Check first (dry run, row-level errors), then import all rows or none.
 * Imported members become Pending Verification with no notification, no
 * consent and no usable password (BD-08, interim): they sign in through
 * "Forgot password". Documents and fees are not imported, so they cannot be
 * approved until the organization decides how to handle them.
 *
 * The uploaded file holds personal data: it lives on the private disk and is
 * deleted when the import finishes or is discarded.
 */
final class MemberImporter
{
    public const PURPOSE = 'member_import';

    /** Confirmed and waiting for the queue: no longer discardable. */
    public const PURPOSE_CONFIRMED = 'member_import_confirmed';

    /** Template columns; gender … designation are master codes, plan_code is optional. */
    public const COLUMNS = [
        'full_name', 'father_or_husband_name', 'date_of_birth', 'gender', 'mobile', 'email', 'address', 'pin_code',
        'education_qualification', 'profession', 'institution_name', 'designation', 'designation_other', 'experience_years', 'plan_code',
    ];

    private const MASTER_TYPES = ['gender', 'education_qualification', 'profession', 'designation'];

    private const MAX_REPORTED_ERRORS = 100;

    public function __construct(
        private readonly MemberProfileWriter $profile,
        private readonly MembershipStatusMachine $status,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Keep the upload privately until the administrator confirms or discards it.
     *
     * @throws MemberImportFailed
     */
    public function receive(UploadedFile $file, User $actor): FileUpload
    {
        $source = (string) $file->getRealPath();
        $this->assertExcelFile($source);
        $this->discardPending($actor);

        $uuid = (string) Str::uuid();
        $path = self::PURPOSE.'/'.now()->format('Y/m').'/'.$uuid.'.xlsx';
        Storage::disk(PrivateFileStore::DISK)->put($path, (string) file_get_contents($source));

        $upload = (new FileUpload)->forceFill([
            'uuid' => $uuid, 'disk' => PrivateFileStore::DISK, 'path' => $path,
            'original_name' => mb_substr((string) preg_replace('/[\p{Cc}\/\\\\:*?"<>|]+/u', '', $file->getClientOriginalName()), 0, 200),
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'size_bytes' => (int) filesize($source), 'sha256' => (string) hash_file('sha256', $source),
            'purpose' => self::PURPOSE, 'uploaded_by_user_id' => $actor->getKey(),
        ]);
        $upload->save();

        return $upload;
    }

    /**
     * @throws MemberImportFailed
     */
    public function check(FileUpload $upload): MemberImportPreview
    {
        return $this->checkRows($this->readRows($upload));
    }

    /**
     * Import everything or nothing; re-checks the file first.
     *
     * @return int imported members
     *
     * @throws MemberImportFailed
     */
    public function import(FileUpload $upload, User $actor): int
    {
        try {
            $preview = $this->check($upload);
            if (! $preview->isClean()) {
                $this->audit->record('members', 'members.import_refused', null, new: $this->fileFacts($upload) + ['rows' => $preview->total, 'errors' => $preview->errorCount], actor: $actor);

                throw new MemberImportFailed(__('members.import.errors.not_clean', ['count' => $preview->errorCount]));
            }

            DB::transaction(function () use ($preview, $upload, $actor): void {
                foreach ($preview->rows as $row) {
                    $this->create($row, $upload, $actor);
                }

                $this->audit->record('members', 'members.imported', null, new: $this->fileFacts($upload) + ['rows' => $preview->total, 'imported' => count($preview->rows)], actor: $actor);
            });

            return count($preview->rows);
        } catch (UniqueConstraintViolationException) {
            // Somebody registered with the same mobile / email after the check.
            $this->audit->record('members', 'members.import_refused', null, new: $this->fileFacts($upload) + ['rows' => $preview->total, 'errors' => 1], actor: $actor);

            throw new MemberImportFailed(__('members.import.errors.changed'));
        } finally {
            $this->discard($upload);
        }
    }

    /**
     * @return bool false when it was confirmed or discarded meanwhile
     */
    public function confirm(FileUpload $upload): bool
    {
        return FileUpload::query()->whereKey($upload->getKey())->where('purpose', self::PURPOSE)->update(['purpose' => self::PURPOSE_CONFIRMED]) === 1;
    }

    public function discard(FileUpload $upload): void
    {
        Storage::disk($upload->disk)->delete($upload->path);
        $upload->forceDelete();
    }

    public function discardPending(User $actor): void
    {
        FileUpload::query()->where('purpose', self::PURPOSE)->where('uploaded_by_user_id', $actor->getKey())->get()
            ->each(fn (FileUpload $upload) => $this->discard($upload));
    }

    /**
     * @throws MemberImportFailed
     */
    private function assertExcelFile(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true || $zip->locateName('xl/workbook.xml') === false) {
            throw new MemberImportFailed(__('members.import.errors.not_excel'));
        }

        // A tiny file can unpack to gigabytes: check before any parser opens it.
        $unpacked = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $unpacked += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();

        if ($unpacked > (int) config('eams.member_import.max_unpacked_mb', 20) * 1048576) {
            throw new MemberImportFailed(__('members.import.errors.too_large'));
        }
    }

    /**
     * @return list<array{line: int, values: array<string, string>}>
     *
     * @throws MemberImportFailed
     */
    private function readRows(FileUpload $upload): array
    {
        $path = Storage::disk($upload->disk)->path($upload->path);
        $this->assertExcelFile($path);

        $maxRows = (int) config('eams.member_import.max_rows', 2000);

        // Read in place (no temporary copy of personal data), values only,
        // first sheet only; formulas are never calculated.
        try {
            $filter = new LimitedReadFilter($maxRows + 1);
            $reader = new XlsxReader;
            $reader->setReadDataOnly(true);
            $reader->setReadFilter($filter);
            $reader->setLoadSheetsOnly($reader->listWorksheetNames($path)[0] ?? '');
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getActiveSheet()->toArray(null, false, false);
            $spreadsheet->disconnectWorksheets();
        } catch (Throwable) {
            throw new MemberImportFailed(__('members.import.errors.not_excel'));
        }

        if ($filter->tooManyRows) {
            throw new MemberImportFailed(__('members.import.errors.too_many_rows', ['max' => $maxRows]));
        }
        if ($filter->tooManyColumns) {
            throw new MemberImportFailed(__('members.import.errors.columns', ['columns' => implode(', ', self::COLUMNS)]));
        }

        $header = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_shift($sheet) ?? []);
        while ($header !== [] && end($header) === '') {
            array_pop($header);
        }
        $missing = array_diff(self::COLUMNS, $header);
        $unknown = array_diff($header, self::COLUMNS);
        if ($missing !== [] || $unknown !== [] || count($header) !== count(array_unique($header))) {
            throw new MemberImportFailed(__('members.import.errors.columns', ['columns' => implode(', ', self::COLUMNS)]));
        }

        $rows = [];
        foreach ($sheet as $index => $cells) {
            $values = [];
            foreach ($header as $i => $column) {
                $values[$column] = self::cell($cells[$i] ?? null, $column);
            }
            if (implode('', $values) === '') {
                continue;
            }
            $rows[] = ['line' => $index + 2, 'values' => $values];
        }

        if ($rows === []) {
            throw new MemberImportFailed(__('members.import.errors.empty'));
        }

        return $rows;
    }

    private static function cell(mixed $value, string $column): string
    {
        if ($column === 'date_of_birth' && is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '.', ''); // 9876543210.0 → 9876543210
        }

        $text = trim((string) $value);

        return $column === 'address' ? str_replace(["\r\n", "\r"], "\n", $text) : (string) preg_replace('/\s+/u', ' ', $text);
    }

    /**
     * @param  list<array{line: int, values: array<string, string>}>  $rows
     */
    private function checkRows(array $rows): MemberImportPreview
    {
        $options = MasterOption::query()->where('is_active', true)->get()->groupBy('type')->map(fn ($group) => $group->pluck('id', 'code'));
        $plans = MembershipPlan::query()->where('is_active', true)->pluck('id', 'code');
        $mobiles = array_filter(array_map(fn ($r) => PhoneNumber::normalize($r['values']['mobile']), $rows));
        $emails = array_map(fn ($r) => mb_strtolower($r['values']['email']), $rows);
        $takenMobiles = User::query()->whereIn('mobile', $mobiles)->pluck('mobile')->flip();
        $takenEmails = User::query()->whereIn('email', $emails)->pluck('email')->map(fn ($e) => mb_strtolower($e))->flip();

        $errors = [];
        $errorCount = 0;
        $valid = [];
        $seen = [];

        foreach ($rows as ['line' => $line, 'values' => $values]) {
            $mobile = PhoneNumber::normalize($values['mobile']);
            $email = mb_strtolower($values['email']);
            $messages = Validator::make($values, $this->rules($options, $plans))->errors()->all();

            if ($mobile === null) {
                $messages[] = __('members.import.errors.mobile');
            }
            foreach (['mobile' => $mobile, 'email' => $email] as $field => $identity) {
                if ($identity === null || $identity === '') {
                    continue;
                }
                if (isset($seen[$field][$identity])) {
                    $messages[] = __('members.import.errors.duplicate_in_file', ['field' => __('membership.fields.'.$field), 'line' => $seen[$field][$identity]]);
                } elseif (isset(($field === 'mobile' ? $takenMobiles : $takenEmails)[$identity])) {
                    $messages[] = __('members.import.errors.duplicate_existing', ['field' => __('membership.fields.'.$field)]);
                }
                $seen[$field][$identity] ??= $line;
            }
            if ($values['designation'] === 'other' && $values['designation_other'] === '') {
                $messages[] = __('membership.checklist.missing.designation_other');
            }
            if (config('eams.registration.unknown_pin') === 'reject' && Location::lookupPin($values['pin_code'])->isEmpty()) {
                $messages[] = __('membership.application.pin_unknown_rejected');
            }

            if ($messages === []) {
                $valid[] = ['mobile' => $mobile, 'email' => $email, 'plan_id' => $plans[$values['plan_code']] ?? null, 'profile' => $this->profileData($values, $options)];

                continue;
            }

            foreach ($messages as $message) {
                $errorCount++;
                if (count($errors) < self::MAX_REPORTED_ERRORS) {
                    $errors[] = __('members.import.errors.row', ['line' => $line, 'message' => $message]);
                }
            }
        }

        return new MemberImportPreview(count($rows), $valid, $errors, $errorCount);
    }

    /**
     * @param  \Illuminate\Support\Collection<string, mixed>  $options
     * @param  \Illuminate\Support\Collection<string, int>  $plans
     * @return array<string, mixed>
     */
    private function rules($options, $plans): array
    {
        $rules = [
            'full_name' => ['required', 'string', 'max:150', new PersonName],
            'father_or_husband_name' => ['required', 'string', 'max:150', new PersonName],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:'.config('eams.registration.date_of_birth_after', '1900-01-01')],
            'email' => ['required', 'email:rfc', 'max:255'],
            'address' => ['required', 'string', 'max:500', new SafeLabel(multiline: true)],
            'pin_code' => ['required', 'regex:'.Location::PIN_PATTERN],
            'institution_name' => ['required', 'string', 'max:200', new SafeLabel],
            'designation_other' => ['nullable', 'string', 'max:150', new SafeLabel],
            'experience_years' => ['required', 'integer', 'between:0,'.(int) config('eams.registration.experience_max_years', 60)],
            'plan_code' => ['nullable', 'in:'.$plans->keys()->implode(',')],
        ];
        foreach (self::MASTER_TYPES as $type) {
            $rules[$type] = ['required', 'in:'.(($options[$type] ?? collect())->keys()->implode(','))];
        }

        return $rules;
    }

    /**
     * @param  array<string, string>  $values
     * @param  \Illuminate\Support\Collection<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function profileData(array $values, $options): array
    {
        $data = array_intersect_key($values, array_flip([...MemberProfileWriter::MEMBER_FIELDS, ...MemberProfileWriter::ADDRESS_FIELDS]));
        foreach (self::MASTER_TYPES as $type) {
            $data[$type.'_option_id'] = $options[$type][$values[$type]];
        }
        $data['designation_other'] = $values['designation_other'] === '' ? null : $values['designation_other'];
        $data['experience_years'] = (int) $values['experience_years'];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function create(array $row, FileUpload $upload, User $actor): void
    {
        $user = (new User)->forceFill([
            'name' => $row['profile']['full_name'],
            'email' => $row['email'],
            'mobile' => $row['mobile'],
            // Random and never known to anyone; a low cost is enough for 40 random characters.
            'password' => Hash::make(Str::random(40), ['rounds' => 4]),
            'role_id' => null,
            'account_status' => User::STATUS_ACTIVE,
            'locale' => (string) config('app.locale', 'en'),
            'remember_token' => Str::random(60),
        ]);
        $user->save();

        $member = new Member;
        $this->status->createImported($member->forceFill([
            'user_id' => $user->getKey(),
            'membership_plan_id' => $row['plan_id'],
            'registration_reference' => RegistrationReference::generate(),
            'submitted_at' => CarbonImmutable::now(),
        ]), $actor, ['import_sha256' => $upload->sha256]);

        $this->profile->write($member, $row['profile']);
    }

    /**
     * @return array<string, mixed>
     */
    private function fileFacts(FileUpload $upload): array
    {
        return ['file' => $upload->original_name, 'sha256' => $upload->sha256];
    }
}
