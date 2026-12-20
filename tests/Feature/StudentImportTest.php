<?php

namespace Tests\Feature;

use App\Models\County;
use App\Models\Form;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private School $school;
    private School $otherSchool;
    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $county = County::forceCreate(['name' => 'Test County']);

        $this->school = School::create([
            'county_id' => $county->id,
            'name' => 'Alpha High',
            'slug' => 'alpha-high',
            'type' => 'mixed',
        ]);

        $this->otherSchool = School::create([
            'county_id' => $county->id,
            'name' => 'Beta High',
            'slug' => 'beta-high',
            'type' => 'mixed',
        ]);

        $this->form = Form::create([
            'name' => 'Form 1',
            'slug' => 'form-1',
            'level' => 1,
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $this->school->id,
            'phone' => '0700000001',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);
    }

    private function importUrl(?School $school = null, ?Form $form = null): string
    {
        $school ??= $this->school;
        $form ??= $this->form;

        return "/schools/{$school->id}/{$school->slug}/forms/{$form->id}/import";
    }

    private function makeSpreadsheetFile(array $rows, string $format = 'xlsx', string $filename = 'students'): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $value) {
                $sheet->setCellValue([$colIndex + 1, $rowIndex + 1], $value);
            }
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_imp_');
        $fullPath = "{$tmpPath}.{$format}";
        @unlink($tmpPath);

        $writer = $format === 'xls' ? new Xls($spreadsheet) : new Xlsx($spreadsheet);
        $writer->save($fullPath);
        $spreadsheet->disconnectWorksheets();

        $mime = $format === 'xls'
            ? 'application/vnd.ms-excel'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return new UploadedFile($fullPath, "{$filename}.{$format}", $mime, null, true);
    }

    private function makeCsvFile(string $content, string $filename = 'students.csv'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_csv_');
        file_put_contents($tmpPath, $content);

        return new UploadedFile($tmpPath, $filename, 'text/csv', null, true);
    }

    public function test_valid_xlsx_upload_imports_students_with_correct_school_and_form(): void
    {
        $file = $this->makeSpreadsheetFile([
            ['Name', 'Adm', 'Stream', 'Gender'],
            ['Alice Wanjiku', '1001', 'East', 'Female'],
            ['Bob Otieno', '1002', 'West', 'Male'],
        ], 'xlsx');

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertRedirect("/schools/{$this->school->id}/{$this->school->slug}");
        $response->assertSessionHas('success', '2 student(s) imported successfully.');

        $this->assertDatabaseCount('students', 2);
        $this->assertDatabaseHas('students', [
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'admission_number' => '1001',
            'name' => 'Alice Wanjiku',
            'gender' => 'F',
        ]);
        $this->assertDatabaseHas('students', [
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'admission_number' => '1002',
            'name' => 'Bob Otieno',
            'gender' => 'M',
        ]);

        // Other school remains isolated
        $this->assertSame(0, Student::where('school_id', $this->otherSchool->id)->count());

        // Temporary uploaded file was cleaned up
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($file->getRealPath());
    }

    public function test_valid_xls_upload_imports_students(): void
    {
        $file = $this->makeSpreadsheetFile([
            ['name', 'admno', 'str', 'gender'],
            ['Carol Njeri', '2001', 'North', 'F'],
        ], 'xls');

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertRedirect("/schools/{$this->school->id}/{$this->school->slug}");
        $this->assertDatabaseHas('students', [
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'admission_number' => '2001',
            'name' => 'Carol Njeri',
            'gender' => 'F',
        ]);
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($file->getRealPath());
    }

    public function test_valid_csv_upload_imports_students_and_reuses_existing_stream(): void
    {
        $existingStream = Stream::create([
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'name' => 'East',
            'slug' => 'east',
        ]);

        $csv = "name,adm,stream,gender\nDavid Kamau,3001,east,M\nEva Achieng,3002,East,F\n";
        $file = $this->makeCsvFile($csv);

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertRedirect("/schools/{$this->school->id}/{$this->school->slug}");
        $this->assertSame(1, Stream::where('school_id', $this->school->id)->where('form_id', $this->form->id)->count());
        $this->assertSame(2, Student::where('stream_id', $existingStream->id)->count());
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($file->getRealPath());
    }

    public function test_invalid_file_extension_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('students.txt', 10, 'text/plain');

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_spoofed_xlsx_content_is_rejected(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_fake_');
        file_put_contents($tmpPath, '<html>not an excel file</html>');
        $file = new UploadedFile($tmpPath, 'fake.xlsx', 'text/html', null, true);

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $this->assertDatabaseCount('students', 0);

        @unlink($tmpPath);
    }

    public function test_file_exceeding_10mb_is_rejected(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_big_');
        $handle = fopen($tmpPath, 'wb');
        fwrite($handle, "PK\x03\x04");
        fseek($handle, (10 * 1024 * 1024) + 1024);
        fwrite($handle, 'x');
        fclose($handle);

        $file = new UploadedFile(
            $tmpPath,
            'large.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $this->assertStringContainsString('10 MB', session('errors')->first('file'));
        $this->assertDatabaseCount('students', 0);

        @unlink($tmpPath);
    }

    public function test_missing_required_columns_are_rejected_and_nothing_saved(): void
    {
        $file = $this->makeCsvFile("name,adm,stream\nJane Doe,4001,East\n", 'missing-gender.csv');

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $error = session('errors')->first('file');
        $this->assertStringContainsString('gender', $error);
        $this->assertStringContainsString('Nothing was saved', $error);
        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('streams', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($file->getRealPath());
    }

    public function test_duplicate_admission_numbers_are_skipped_without_failing_valid_rows(): void
    {
        $stream = Stream::create([
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'name' => 'East',
            'slug' => 'east',
        ]);

        Student::create([
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'stream_id' => $stream->id,
            'admission_number' => '5001',
            'name' => 'Existing Student',
            'gender' => 'M',
        ]);

        // Row 2 duplicates DB ('5001'), Row 3 is valid ('5002'), Row 4 duplicates Row 3 ('5002', case-insensitive)
        $csv = "name,adm,stream,gender\nDup DB,5001,East,M\nFresh Student,5002,East,F\nDup File,5002,East,F\n";
        $file = $this->makeCsvFile($csv);

        $response = $this->actingAs($this->admin)
            ->from($this->importUrl())
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertRedirect($this->importUrl());
        $response->assertSessionHas('success', '1 student(s) imported, 2 row(s) skipped.');

        $result = session('import_result');
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['skipped']);
        $this->assertCount(2, $result['failures']);
        $this->assertSame(2, Student::where('school_id', $this->school->id)->count());
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($file->getRealPath());
    }

    public function test_all_duplicate_rows_rolls_back_and_reports_error(): void
    {
        $stream = Stream::create([
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'name' => 'East',
            'slug' => 'east',
        ]);

        Student::create([
            'school_id' => $this->school->id,
            'form_id' => $this->form->id,
            'stream_id' => $stream->id,
            'admission_number' => '6001',
            'name' => 'Existing Student',
            'gender' => 'M',
        ]);

        $file = $this->makeCsvFile("name,adm,stream,gender\nDup One,6001,NewStream,M\n");

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $this->assertStringContainsString('0 students were imported', session('errors')->first('file'));
        $this->assertSame(1, Student::where('school_id', $this->school->id)->count());
        $this->assertSame(1, Stream::where('school_id', $this->school->id)->count());

        @unlink($file->getRealPath());
    }

    public function test_php_no_tmp_dir_upload_error_is_logged_and_hides_server_paths(): void
    {
        Log::spy();

        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_err_');
        file_put_contents($tmpPath, 'dummy');
        $file = new UploadedFile($tmpPath, 'students.xlsx', null, UPLOAD_ERR_NO_TMP_DIR, false);

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $message = session('errors')->first('file');

        $this->assertStringContainsString('temporary storage issue', $message);
        $this->assertStringNotContainsString('C:\\', $message);
        $this->assertStringNotContainsString('/tmp', $message);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $msg, array $context) => str_contains($msg, 'UPLOAD_ERR_NO_TMP_DIR')
                && ($context['error_code'] ?? null) === UPLOAD_ERR_NO_TMP_DIR
                && ($context['error_name'] ?? null) === 'UPLOAD_ERR_NO_TMP_DIR');

        @unlink($tmpPath);
    }

    public function test_corrupt_xlsx_returns_parsing_error_and_cleans_up_temp_file(): void
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'stu_corrupt_');
        file_put_contents($tmpPath, "PK\x03\x04corrupt-zip-content");
        $file = new UploadedFile(
            $tmpPath,
            'corrupt.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->admin)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertSessionHasErrors(['file']);
        $this->assertStringContainsString('could not be read', session('errors')->first('file'));
        $this->assertEmpty(Storage::disk('local')->allFiles('imports/students'));

        @unlink($tmpPath);
    }

    public function test_unauthorized_teacher_cannot_import_students(): void
    {
        $teacher = User::create([
            'name' => 'Teacher',
            'school_id' => $this->school->id,
            'phone' => '0700000002',
            'email' => 'teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $file = $this->makeCsvFile("name,adm,stream,gender\nAlice,7001,East,F\n");

        $response = $this->actingAs($teacher)
            ->post($this->importUrl(), ['file' => $file]);

        $response->assertForbidden();
        $this->assertDatabaseCount('students', 0);

        @unlink($file->getRealPath());
    }
}
