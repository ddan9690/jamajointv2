<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetOtpController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamAdminController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamPaperController;
use App\Http\Controllers\ExamSchoolController;
use App\Http\Controllers\GradingSystemController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\MarkEntryController;
use App\Http\Controllers\Pdf\AllReportsPdfController;
use App\Http\Controllers\Pdf\MySchoolResultsPdfController;
use App\Http\Controllers\Pdf\OverallStudentRankingPdfController;
use App\Http\Controllers\Pdf\PdfReportStatusController;
use App\Http\Controllers\Pdf\SchoolRankingPdfController;
use App\Http\Controllers\Pdf\TopStudentsPdfController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\SchoolStudentsImportController;
use App\Http\Controllers\StreamController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\SubjectPaperController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/about', [InfoController::class, 'about'])->name('info.about');
Route::get('/faq', [InfoController::class, 'faq'])->name('info.faq');
Route::get('/privacy-policy', [InfoController::class, 'privacy'])->name('info.privacy');
Route::get('/terms', [InfoController::class, 'terms'])->name('info.terms');
Route::get('/sitemap.xml', [InfoController::class, 'sitemap'])->name('info.sitemap');

/*
|--------------------------------------------------------------------------
| Guest
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetOtpController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetOtpController::class, 'sendOtp'])->name('password.email');

    Route::get('/verify-otp', [PasswordResetOtpController::class, 'showVerifyForm'])->name('password.otp.verify.form');
    Route::post('/verify-otp', [PasswordResetOtpController::class, 'verifyOtp'])->name('password.otp.verify');
    Route::post('/resend-otp', [PasswordResetOtpController::class, 'resendOtp'])->name('password.otp.resend');

    Route::get('/reset-password', [PasswordResetOtpController::class, 'showResetForm'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetOtpController::class, 'resetPassword'])->name('password.update.otp');
});

/*
|--------------------------------------------------------------------------
| Authenticated
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/online-list', [DashboardController::class, 'onlineList'])->name('dashboard.online-list');
    Route::post('/dashboard/heartbeat', [DashboardController::class, 'heartbeat'])->name('dashboard.heartbeat');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Profile
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
    });

    // Users Management (Super Admin)
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::patch('/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('toggle-status');
        Route::patch('/{user}/toggle-super', [UserController::class, 'toggleSuperAdmin'])->name('toggle-super');
        Route::post('/{user}/reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    // Grading Systems
    Route::resource('grading-systems', GradingSystemController::class);

    // Exams
    Route::prefix('exams')->name('exams.')->group(function () {
        Route::get('/', [ExamController::class, 'index'])->name('index');
        Route::post('/', [ExamController::class, 'store'])->name('store');
        Route::get('/{id}/{slug}', [ExamController::class, 'show'])->name('show');
        Route::put('/{id}/{slug}', [ExamController::class, 'update'])->name('update');
        Route::patch('/{id}/{slug}/settings', [ExamController::class, 'updateSettings'])->name('settings');
        Route::delete('/{id}/{slug}', [ExamController::class, 'destroy'])->name('destroy');

        // Papers of an exam
        Route::put('/{id}/{slug}/papers', [ExamPaperController::class, 'update'])->name('papers.update');

        // Schools taking part in an exam
        Route::get('/{id}/{slug}/schools', [ExamSchoolController::class, 'index'])->name('schools.index');
        Route::post('/{id}/{slug}/schools', [ExamSchoolController::class, 'store'])->name('schools.store');
        Route::delete('/{id}/{slug}/schools/{school}', [ExamSchoolController::class, 'destroy'])->name('schools.destroy');

        // Exam admins (super admin). "search" is declared before {user} routes.
        Route::get('/{id}/{slug}/admins', [ExamAdminController::class, 'index'])->name('admins.index');
        Route::get('/{id}/{slug}/admins/search', [ExamAdminController::class, 'search'])->name('admins.search');
        Route::post('/{id}/{slug}/admins', [ExamAdminController::class, 'store'])->name('admins.store');
        Route::delete('/{id}/{slug}/admins/{user}', [ExamAdminController::class, 'destroy'])->name('admins.destroy');

        // Mark entry: schools -> streams -> papers -> marks table
        Route::get('/{id}/{slug}/marks', [MarkEntryController::class, 'index'])->name('marks.index');
        Route::get('/{id}/{slug}/marks/marksheets', [MarkEntryController::class, 'marksheets'])->name('marks.marksheets');
        Route::get('/{id}/{slug}/marks/marksheets/schools/{school}/{schoolSlug}/pdf', [MarkEntryController::class, 'downloadMarksheet'])->name('marks.marksheets.pdf');
        Route::get('/{id}/{slug}/marks/schools/{school}/{schoolSlug}', [MarkEntryController::class, 'school'])->name('marks.school');
        Route::get('/{id}/{slug}/marks/schools/{school}/{schoolSlug}/streams/{stream}/{streamSlug}', [MarkEntryController::class, 'stream'])->name('marks.stream');
        Route::get('/{id}/{slug}/marks/schools/{school}/{schoolSlug}/streams/{stream}/{streamSlug}/papers/{paper}', [MarkEntryController::class, 'entry'])->name('marks.entry');
        Route::post('/{id}/{slug}/marks/schools/{school}/{schoolSlug}/streams/{stream}/{streamSlug}/papers/{paper}', [MarkEntryController::class, 'store'])->name('marks.store');

        // Results & processing
        Route::get('/{id}/{slug}/results', [ResultsController::class, 'index'])->name('results.show');
        Route::get('/{id}/{slug}/results/schools', [ResultsController::class, 'schoolRanking'])->name('results.schools');
        Route::get('/{id}/{slug}/results/schools/data', [ResultsController::class, 'schoolRankingData'])->name('results.schools.data');
        Route::get('/{id}/{slug}/results/schools/{school}/{schoolSlug}', [ResultsController::class, 'schoolPerformance'])->name('results.schools.show');
        Route::get('/{id}/{slug}/results/schools/{school}/{schoolSlug}/data', [ResultsController::class, 'schoolPerformanceData'])->name('results.schools.show.data');
        Route::get('/{id}/{slug}/results/students', [ResultsController::class, 'studentRanking'])->name('results.students');
        Route::get('/{id}/{slug}/results/students/data', [ResultsController::class, 'studentRankingData'])->name('results.students.data');
        Route::get('/{id}/{slug}/results/students/search', [ResultsController::class, 'searchStudent'])->name('results.students.search');
        Route::get('/{id}/{slug}/results/students/{student}', [ResultsController::class, 'studentResult'])->whereNumber('student')->name('results.students.show');
        Route::get('/{id}/{slug}/results/top-students', [ResultsController::class, 'topStudents'])->name('results.top-students');
        Route::get('/{id}/{slug}/results/top-students/data', [ResultsController::class, 'topStudentsData'])->name('results.top-students.data');
        Route::get('/{id}/{slug}/results/my-school', [ResultsController::class, 'mySchoolResults'])->name('results.my-school');
        Route::get('/{id}/{slug}/results/my-school/data', [ResultsController::class, 'mySchoolResultsData'])->name('results.my-school.data');

        // PDF report generation & secure downloads (single combined PDF + 4 standalone PDFs)
        Route::prefix('/{id}/{slug}/results/pdf')->name('results.pdf.')->group(function () {
            Route::post('/all', AllReportsPdfController::class)->name('all');
            Route::post('/school-ranking', SchoolRankingPdfController::class)->name('school-ranking');
            Route::post('/my-school', MySchoolResultsPdfController::class)->name('my-school');
            Route::post('/overall-students', OverallStudentRankingPdfController::class)->name('overall-students');
            Route::post('/top-students', TopStudentsPdfController::class)->name('top-students');
            Route::get('/generations/{generation}/status', [PdfReportStatusController::class, 'status'])->whereUuid('generation')->name('status');
            Route::get('/generations/{generation}/download', [PdfReportStatusController::class, 'download'])->whereUuid('generation')->name('download');
            Route::post('/generations/{generation}/retry', [PdfReportStatusController::class, 'retry'])->whereUuid('generation')->name('retry');
        });

        Route::get('/{id}/{slug}/processing', [ResultsController::class, 'processing'])->name('processing');
    });

    // Subjects and their papers (super admin)
    Route::prefix('subjects')->name('subjects.')->group(function () {
        Route::get('/', [SubjectController::class, 'index'])
            ->middleware('can:viewAny,App\Models\Subject')->name('index');
        Route::post('/', [SubjectController::class, 'store'])
            ->middleware('can:create,App\Models\Subject')->name('store');

        Route::put('/{subject}/{slug}', [SubjectController::class, 'update'])
            ->middleware('can:update,subject')->name('update');
        Route::patch('/{subject}/{slug}/toggle', [SubjectController::class, 'toggle'])
            ->middleware('can:update,subject')->name('toggle');
        Route::delete('/{subject}/{slug}', [SubjectController::class, 'destroy'])
            ->middleware('can:delete,subject')->name('destroy');

        Route::middleware('can:manage,subject')->group(function () {
            Route::get('/{subject}/{slug}/papers', [SubjectPaperController::class, 'index'])->name('papers.index');
            Route::post('/{subject}/{slug}/papers', [SubjectPaperController::class, 'store'])->name('papers.store');
            Route::put('/{subject}/{slug}/papers/{paper}', [SubjectPaperController::class, 'update'])->name('papers.update');
            Route::delete('/{subject}/{slug}/papers/{paper}', [SubjectPaperController::class, 'destroy'])->name('papers.destroy');
        });
    });

    // Schools
    Route::prefix('schools')->name('schools.')->group(function () {
        Route::get('/', [SchoolController::class, 'index'])
            ->middleware('can:viewAny,App\Models\School')->name('index');
        Route::get('/create', [SchoolController::class, 'create'])
            ->middleware('can:create,App\Models\School')->name('create');
        Route::post('/', [SchoolController::class, 'store'])
            ->middleware('can:create,App\Models\School')->name('store');

        Route::get('/{school}/{slug}', [SchoolController::class, 'show'])
            ->middleware('can:view,school')->name('show');
        Route::get('/{school}/{slug}/edit', [SchoolController::class, 'edit'])
            ->middleware('can:update,school')->name('edit');
        Route::put('/{school}/{slug}', [SchoolController::class, 'update'])
            ->middleware('can:update,school')->name('update');
        Route::delete('/{school}/{slug}', [SchoolController::class, 'destroy'])
            ->middleware('can:delete,school')->name('destroy');

        // Streams, students and imports of a school
        Route::middleware('can:manage,school')->group(function () {
            Route::post('/{school}/{slug}/streams', [StreamController::class, 'store'])->name('streams.store');
            Route::put('/{school}/{slug}/streams/{stream}', [StreamController::class, 'update'])->name('streams.update');
            Route::delete('/{school}/{slug}/streams/{stream}', [StreamController::class, 'destroy'])->name('streams.destroy');
            Route::get('/{school}/{slug}/streams/{stream}/{streamSlug}', [StreamController::class, 'show'])->name('streams.show');

            Route::post('/{school}/{slug}/streams/{stream}/{streamSlug}/students', [StudentController::class, 'store'])->name('students.store');
            Route::delete('/{school}/{slug}/streams/{stream}/{streamSlug}/students', [StudentController::class, 'destroyMany'])->name('students.destroyMany');
            Route::get('/{school}/{slug}/streams/{stream}/{streamSlug}/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
            Route::put('/{school}/{slug}/streams/{stream}/{streamSlug}/students/{student}', [StudentController::class, 'update'])->name('students.update');

            Route::get('/{school}/{slug}/student-search', [StudentController::class, 'search'])->name('students.search');
            Route::delete('/{school}/{slug}/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');

            Route::prefix('/{school}/{slug}')->group(function () {
                Route::get('/forms/{form}/import', [SchoolStudentsImportController::class, 'create'])->name('students.import.create');
                Route::post('/forms/{form}/import', [SchoolStudentsImportController::class, 'store'])->name('students.import.store');
                Route::get('/import/{importId}/status', [SchoolStudentsImportController::class, 'status'])->whereUuid('importId')->name('students.import.status');
                Route::post('/import/{importId}/cancel', [SchoolStudentsImportController::class, 'cancel'])->whereUuid('importId')->name('students.import.cancel');
            });
        });
    });
});