<?php

use App\Http\Controllers\{BackupController,LearningController,PlannerController,ProfitController,ReportController,WorkflowController};
use App\Http\Middleware\Role;
use Illuminate\Support\Facades\Route;

Route::get('/work/{task}/file/{student}',[LearningController::class,'download'])->middleware(Role::class.':GiaoVien,HocVien');

Route::middleware(Role::class.':Admin')->group(function () {
    Route::get('/profit',[ProfitController::class,'index']);
    Route::post('/profit',[ProfitController::class,'save']);
});

Route::get('/progress',[LearningController::class,'progress']);
Route::get('/reports',[ReportController::class,'index']);
Route::get('/work',[LearningController::class,'work'])->middleware(Role::class.':GiaoVien,HocVien');
Route::get('/leaves',[WorkflowController::class,'leaves'])->middleware(Role::class.':Admin,HocVien');
Route::post('/leaves',[WorkflowController::class,'requestLeave'])->middleware(Role::class.':HocVien');
Route::post('/work',[LearningController::class,'assign'])->middleware(Role::class.':GiaoVien');
Route::post('/work/grade',[LearningController::class,'grade'])->middleware(Role::class.':GiaoVien');
Route::post('/work/{id}/submit',[LearningController::class,'submit'])->middleware(Role::class.':HocVien');

Route::middleware(Role::class.':Admin')->group(function () {
    Route::post('/leaves/{id}',[WorkflowController::class,'decide']);
    Route::match(['get','post'],'/transfers',[WorkflowController::class,'transfers']);
    Route::match(['get','post'],'/planner',[PlannerController::class,'index']);
    Route::post('/payroll',[WorkflowController::class,'payroll']);
    Route::match(['get','post'],'/backups',[BackupController::class,'index'])->middleware('throttle:20,1,backups');
});

Route::get('/live',function (\App\Services\Center $c) {
    return response()->json(['unread'=>$c->unreadCount(),'user'=>session('account.TenDangNhap')])->header('Cache-Control','private, no-store');
});
