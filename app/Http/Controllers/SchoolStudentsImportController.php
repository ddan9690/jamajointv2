<?php

namespace App\Http\Controllers;

use App\Imports\SchoolStudentsImport;
use App\Models\Form;
use App\Models\School;
use App\Services\ExamSnapshotInvalidator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception as PhpSpreadsheetException;
use Throwable;

class SchoolStudentsImportController extends Controller
{
    public const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    private const ALLOWED_EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const READER_TYPES = [
        'xlsx' => ExcelFormat::XLSX,
        'xls' => ExcelFormat::XLS,
        'csv' => ExcelFormat::CSV,
    ];

    private const ALLOWED_MIMES = [
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
        'xls' => [
            'application/vnd.ms-excel',
            'application/x-ole-storage',
            'application/cdfv2',
            'application/cdfv2-corrupt',
            'application/x-msexcel',
            'application/octet-stream',
        ],
        'csv' => [
            'text/csv',
            'text/plain',
            'text/x-csv',
            'application/csv',
            'application/x-csv',
            'application/vnd.ms-excel',
            'text/comma-separated-values',
            'application/octet-stream',
        ],
    ];

    public function create(School $school, string $slug, Form $form)
    {
        abort_unless($school->slug === $slug, 404);

        return Inertia::render('Schools/StudentsImport', [
            'school' => $school->only('id', 'slug', 'name'),
            'form' => $form->only('id', 'name'),
        ]);
    }

    /** Validates upload, safely stores the file, runs the import atomically, and cleans up. */
    public function store(Request $request, School $school, string $slug, Form $form)
    {
        abort_unless($school->slug === $slug, 404);

        $file = $request->file('file');

        if (! $file || ! $file->isValid()) {
            $this->handleUploadFailure($file, $request, $school, $form);
        }

        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Only Excel or CSV files (.xlsx, .xls, .csv) are accepted.',
            ]);
        }

        $fileSize = (int) $file->getSize();

        if ($fileSize <= 0) {
            throw ValidationException::withMessages([
                'file' => 'The selected file is empty. Please choose a valid Excel or CSV file.',
            ]);
        }

        if ($fileSize > self::MAX_FILE_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'The selected file is too large. Please ensure it is under 10 MB.',
            ]);
        }

        if (! $this->isValidMimeAndContent($file, $extension)) {
            Log::warning('Student import rejected due to MIME or content mismatch.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'extension' => $extension,
                'detected_mime' => $file->getMimeType(),
                'original_name' => $file->getClientOriginalName(),
                'size' => $fileSize,
            ]);

            throw ValidationException::withMessages([
                'file' => 'The uploaded file content does not match a valid .xlsx, .xls, or .csv spreadsheet.',
            ]);
        }

        if (! $this->ensureExcelTempDirWritable()) {
            Log::error('Student import Excel temporary directory is not writable.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'excel_temp_path' => config('excel.temporary_files.local_path'),
            ]);

            throw ValidationException::withMessages([
                'file' => 'The server encountered a temporary storage issue while preparing to process the file. Please try again.',
            ]);
        }

        $storedPath = $this->storeUploadedFile($file, $extension, $request, $school, $form);

        $import = new SchoolStudentsImport($school, $form);
        $readerType = self::READER_TYPES[$extension];

        try {
            DB::transaction(fn () => Excel::import($import, $storedPath, 'local', $readerType));
        } catch (InvalidArgumentException $e) {
            Log::info('Student import validation error.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'reason' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'file' => $e->getMessage() . ' Nothing was saved.',
            ]);
        } catch (PhpSpreadsheetException $e) {
            Log::error('Student import spreadsheet parsing failed.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'extension' => $extension,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'file' => 'The uploaded spreadsheet could not be read. Please verify the file is not corrupted and is a valid .xlsx, .xls, or .csv file. Nothing was saved.',
            ]);
        } catch (QueryException $e) {
            Log::error('Student import database error.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'sql_state' => $e->errorInfo[0] ?? null,
                'driver_code' => $e->errorInfo[1] ?? null,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'file' => 'A database error occurred while saving the imported students. Nothing was saved.',
            ]);
        } catch (Throwable $e) {
            Log::error('Student import unexpected processing error.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'exception' => $e::class,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw ValidationException::withMessages([
                'file' => 'An unexpected error occurred while processing the student rows. Nothing was saved.',
            ]);
        } finally {
            $this->cleanupStoredFile($storedPath);
        }

        if ($import->imported === 0) {
            $sampleReason = $import->failures[0] ?? 'No valid student rows were found.';

            throw ValidationException::withMessages([
                'file' => "0 students were imported because every row had errors (e.g., {$sampleReason}). Nothing was saved.",
            ]);
        }

        // Student::insert() bypasses Eloquent model observers, so invalidate exam snapshots explicitly.
        app(ExamSnapshotInvalidator::class)->invalidateForSchoolAndForm(
            $school->id,
            $form->id,
            'students_imported'
        );

        $summary = [
            'imported' => $import->imported,
            'streams_created' => $import->streamsCreated,
            'streams_used' => count($import->byStream),
            'skipped' => $import->skipped,
            'failures' => $import->failures,
            'by_stream' => $import->byStream,
        ];

        if ($import->skipped > 0) {
            return back()->with([
                'success' => "{$import->imported} student(s) imported, {$import->skipped} row(s) skipped.",
                'import_result' => $summary,
            ]);
        }

        return redirect("/schools/{$school->id}/{$school->slug}")
            ->with('success', "{$import->imported} student(s) imported successfully.");
    }

    private function handleUploadFailure(?UploadedFile $file, Request $request, School $school, Form $form): never
    {
        $errorCode = $file ? $file->getError() : UPLOAD_ERR_NO_FILE;
        [$errorName, $errorMeaning] = $this->describePhpUploadError($errorCode);

        $uploadTmpDir = (string) ini_get('upload_tmp_dir');
        $sysTmpDir = (string) sys_get_temp_dir();

        Log::error("Student import file upload failed. {$errorName} (code {$errorCode}): {$errorMeaning}", [
            'school_id' => $school->id,
            'form_id' => $form->id,
            'user_id' => $request->user()?->id,
            'error_code' => $errorCode,
            'error_name' => $errorName,
            'error_meaning' => $errorMeaning,
            'original_name' => $file?->getClientOriginalName(),
            'php_sapi' => PHP_SAPI,
            'file_uploads' => ini_get('file_uploads'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'upload_tmp_dir' => $uploadTmpDir !== '' ? $uploadTmpDir : null,
            'upload_tmp_dir_exists' => $uploadTmpDir !== '' ? is_dir($uploadTmpDir) : null,
            'upload_tmp_dir_writable' => $uploadTmpDir !== '' ? is_writable($uploadTmpDir) : null,
            'sys_temp_dir' => $sysTmpDir !== '' ? $sysTmpDir : null,
            'sys_temp_dir_exists' => $sysTmpDir !== '' ? is_dir($sysTmpDir) : null,
            'sys_temp_dir_writable' => $sysTmpDir !== '' ? is_writable($sysTmpDir) : null,
        ]);

        $message = match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The selected file is too large. Please ensure it is under 10 MB.',
            UPLOAD_ERR_PARTIAL => 'The file upload was interrupted before completing. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose an Excel or CSV file to import.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'The server encountered a temporary storage issue while receiving the file. Please try again.',
            UPLOAD_ERR_EXTENSION => 'The file upload was blocked by a server extension. Please contact an administrator.',
            default => 'The file could not be uploaded due to a temporary server issue. Please try again.',
        };

        throw ValidationException::withMessages(['file' => $message]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function describePhpUploadError(int $errorCode): array
    {
        return match ($errorCode) {
            UPLOAD_ERR_OK => ['UPLOAD_ERR_OK', 'No error; the file uploaded with success.'],
            UPLOAD_ERR_INI_SIZE => ['UPLOAD_ERR_INI_SIZE', 'The uploaded file exceeds the upload_max_filesize directive in php.ini.'],
            UPLOAD_ERR_FORM_SIZE => ['UPLOAD_ERR_FORM_SIZE', 'The uploaded file exceeds the MAX_FILE_SIZE directive specified in the HTML form.'],
            UPLOAD_ERR_PARTIAL => ['UPLOAD_ERR_PARTIAL', 'The uploaded file was only partially uploaded.'],
            UPLOAD_ERR_NO_FILE => ['UPLOAD_ERR_NO_FILE', 'No file was uploaded.'],
            UPLOAD_ERR_NO_TMP_DIR => ['UPLOAD_ERR_NO_TMP_DIR', 'Missing or inaccessible temporary folder for PHP file uploads.'],
            UPLOAD_ERR_CANT_WRITE => ['UPLOAD_ERR_CANT_WRITE', 'Failed to write the uploaded file to disk.'],
            UPLOAD_ERR_EXTENSION => ['UPLOAD_ERR_EXTENSION', 'A PHP extension stopped the file upload.'],
            default => ['UPLOAD_ERR_UNKNOWN', 'Unknown PHP file upload error.'],
        };
    }

    private function isValidMimeAndContent(UploadedFile $file, string $extension): bool
    {
        $detectedMime = strtolower((string) $file->getMimeType());
        $allowedMimes = self::ALLOWED_MIMES[$extension] ?? [];

        if ($detectedMime !== '' && ! in_array($detectedMime, $allowedMimes, true)) {
            return false;
        }

        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return false;
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            return match ($extension) {
                'xlsx' => $this->isZipHeader((string) fread($handle, 4)),
                'xls' => $this->isOle2Header((string) fread($handle, 8)),
                'csv' => ! str_contains((string) fread($handle, 8192), "\0"),
                default => false,
            };
        } finally {
            fclose($handle);
        }
    }

    private function isZipHeader(string $bytes): bool
    {
        return in_array($bytes, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true);
    }

    private function isOle2Header(string $bytes): bool
    {
        return $bytes === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    }

    private function ensureExcelTempDirWritable(): bool
    {
        $tempPath = config('excel.temporary_files.local_path');

        if (! is_string($tempPath) || $tempPath === '') {
            return true;
        }

        if (! File::isDirectory($tempPath)) {
            try {
                File::makeDirectory($tempPath, 0755, true, true);
            } catch (Throwable) {
                return false;
            }
        }

        return is_dir($tempPath) && is_writable($tempPath);
    }

    private function storeUploadedFile(
        UploadedFile $file,
        string $extension,
        Request $request,
        School $school,
        Form $form
    ): string {
        $filename = Str::uuid()->toString() . '.' . $extension;
        $storedPath = $file->storeAs('imports/students', $filename, 'local');

        if ($storedPath === false || $storedPath === '') {
            Log::error('Student import failed to persist uploaded file to local storage.', [
                'school_id' => $school->id,
                'form_id' => $form->id,
                'user_id' => $request->user()?->id,
                'extension' => $extension,
            ]);

            throw ValidationException::withMessages([
                'file' => 'The server encountered a temporary storage issue while saving the uploaded file. Please try again.',
            ]);
        }

        return $storedPath;
    }

    private function cleanupStoredFile(string $storedPath): void
    {
        try {
            Storage::disk('local')->delete($storedPath);
        } catch (Throwable $e) {
            Log::warning('Failed to clean up temporary student import file.', [
                'path' => $storedPath,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
