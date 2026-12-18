<?php

use App\Http\Controllers\{AcademicController, AccountController, AuditController, AuthController, CourseController, DashboardController, DataController, EnrollmentController, ExportController, FinanceController, NotificationController, ScheduleController, ScheduleRequestController, SystemController, TimesheetController, WorkloadController};
use App\Http\Middleware\{Account, Role};
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::get('/login/google', [AuthController::class, 'google'])->middleware('throttle:10,1,google-start');
Route::get('/login/google/callback', [AuthController::class, 'googleCallback'])->middleware('throttle:15,1,google-return');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1,login');

// Mỗi bucket throttle có prefix riêng: nếu dùng cùng key mặc định (domain|IP),
// giới hạn nhỏ nhất sẽ chặn oan các route khác sau vài chục request/phút.
Route::middleware([Account::class, 'throttle:240,1,web'])->group(function () {
    require __DIR__.'/features.php';
    Route::get('/', [DashboardController::class, 'index']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/profile', [DataController::class, 'profile']);
    Route::post('/profile', [DataController::class, 'profileSave']);
    Route::post('/profile/password', [DataController::class, 'password'])->middleware('throttle:10,1,password');

    Route::get('/data/{c}', [DataController::class, 'listing']);
    Route::post('/data/{c}', [DataController::class, 'save'])->middleware([Role::class . ':Admin', 'throttle:60,1,data']);
    Route::post('/data/{c}/status', [DataController::class, 'status'])->middleware([Role::class . ':Admin', 'throttle:60,1,data']);
    Route::get('/class/{id}', [DataController::class, 'classDetail']);

    Route::get('/academic/attendance', [AcademicController::class, 'attendance']);
    Route::post('/academic/attendance', [AcademicController::class, 'attendanceSave'])->middleware([Role::class . ':Admin,GiaoVien', 'throttle:60,1,academic']);
    Route::get('/academic/grades', [AcademicController::class, 'grades']);
    Route::post('/academic/grades', [AcademicController::class, 'gradesSave'])->middleware([Role::class . ':Admin,GiaoVien', 'throttle:60,1,academic']);
    Route::get('/academic/schedule', [AcademicController::class, 'schedule']);
    Route::get('/academic/history', [AcademicController::class, 'history']);

    Route::get('/export/{type}', [ExportController::class, 'download'])->middleware('throttle:30,1,export');

    Route::get('/schedule/requests', [ScheduleRequestController::class, 'index'])->middleware(Role::class . ':Admin,GiaoVien');
    Route::post('/schedule/requests', [ScheduleRequestController::class, 'store'])->middleware([Role::class . ':GiaoVien', 'throttle:20,1,schedule-request']);
    Route::post('/schedule/requests/respond', [ScheduleRequestController::class, 'respond'])->middleware([Role::class . ':GiaoVien', 'throttle:30,1,schedule-request']);
    Route::post('/schedule/requests/approve', [ScheduleRequestController::class, 'approve'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule-request']);
    Route::post('/schedule/requests/reject', [ScheduleRequestController::class, 'reject'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule-request']);
    Route::post('/schedule/requests/cancel', [ScheduleRequestController::class, 'cancel'])->middleware([Role::class . ':GiaoVien', 'throttle:20,1,schedule-request']);
    Route::get('/schedule', [ScheduleController::class, 'index'])->middleware(Role::class . ':Admin,HocVien');
    Route::post('/schedule/generate', [ScheduleController::class, 'generate'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule']);
    Route::post('/schedule/move', [ScheduleController::class, 'move'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule']);
    Route::post('/schedule/cancel', [ScheduleController::class, 'cancel'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule']);
    Route::post('/schedule/substitute', [ScheduleController::class, 'substitute'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule']);
    Route::post('/schedule/makeup', [ScheduleController::class, 'makeup'])->middleware([Role::class . ':Admin', 'throttle:30,1,schedule']);
    Route::get('/workload', [WorkloadController::class, 'index'])->middleware(Role::class . ':Admin');
    Route::get('/timesheet', [TimesheetController::class, 'index'])->middleware(Role::class . ':Admin,GiaoVien');
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1,notif-read');

    Route::get('/courses', [CourseController::class, 'index']);
    Route::post('/courses/register', [CourseController::class, 'register'])->middleware([Role::class . ':HocVien', 'throttle:20,1,course-register']);
    Route::post('/courses/cancel', [CourseController::class, 'cancel'])->middleware([Role::class . ':HocVien', 'throttle:20,1,course-register']);

    Route::get('/finance', [FinanceController::class, 'index'])->middleware(Role::class . ':Admin,HocVien');
    Route::get('/finance/receipt/{id}', [FinanceController::class, 'receipt'])->middleware(Role::class . ':Admin,HocVien');
    Route::post('/finance/pay', [FinanceController::class, 'pay'])->middleware([Role::class . ':Admin', \App\Http\Middleware\FinanceWrite::class, 'throttle:30,1,finance']);
    Route::post('/finance/method', [FinanceController::class, 'updateMethod'])->middleware([Role::class . ':Admin', \App\Http\Middleware\FinanceWrite::class, 'throttle:30,1,finance-method']);
    Route::post('/finance/confirm-cash', [FinanceController::class, 'confirmCash'])->middleware([Role::class . ':Admin', \App\Http\Middleware\FinanceWrite::class, 'throttle:30,1,finance-cash']);
    Route::post('/finance/qr-confirm', [FinanceController::class, 'confirmQr'])->middleware([Role::class . ':HocVien', \App\Http\Middleware\FinanceWrite::class, 'throttle:30,1,finance-qr']);

    Route::middleware(Role::class . ':Admin')->group(function () {
        Route::get('/enrollment', [EnrollmentController::class, 'index']);
        Route::post('/enrollment', [EnrollmentController::class, 'store'])->middleware('throttle:30,1,enrollment');
        Route::get('/enrollment/requests', [CourseController::class, 'requests']);
        Route::post('/enrollment/requests/assign', [CourseController::class, 'assign'])->middleware('throttle:30,1,course-requests');
        Route::post('/enrollment/requests/reject', [CourseController::class, 'reject'])->middleware('throttle:30,1,course-requests');
        Route::post('/enrollment/requests/notify', [CourseController::class, 'notifySchedule'])->middleware('throttle:20,1,course-requests');
        Route::get('/accounts', [AccountController::class, 'index']);
        Route::post('/accounts', [AccountController::class, 'store'])->middleware('throttle:20,1,accounts');
        Route::post('/accounts/reset', [AccountController::class, 'reset'])->middleware('throttle:20,1,accounts');
        Route::post('/accounts/toggle', [AccountController::class, 'toggle'])->middleware('throttle:20,1,accounts');
        Route::post('/finance/monthly', [FinanceController::class, 'monthly'])->middleware('throttle:10,1,finance-billing');
        Route::get('/notifications/send', [NotificationController::class, 'compose']);
        Route::post('/notifications/send', [NotificationController::class, 'send'])->middleware('throttle:10,1,notif-send');
        Route::get('/audit', [AuditController::class, 'index']);
        Route::get('/health', [SystemController::class, 'health']);
    });

    Route::get('/graph', [SystemController::class, 'graph']);
});
