<?php

use App\Http\Controllers\HrController;
use Illuminate\Support\Facades\Route;

// ---------- الموظفون ----------
Route::get('/hr/employees', [HrController::class, 'employees'])->name('hr.employees');
Route::get('/hr/employees/create', [HrController::class, 'createEmployee'])->name('hr.employees.create');
Route::post('/hr/employees', [HrController::class, 'storeEmployee'])->name('hr.employees.store');
Route::get('/hr/employees/{employee}', [HrController::class, 'showEmployee'])->name('hr.employees.show');

// ---------- الحضور ----------
Route::get('/hr/attendance', [HrController::class, 'attendance'])->name('hr.attendance');
Route::post('/hr/attendance', [HrController::class, 'storeAttendance'])->name('hr.attendance.store');

// ---------- الإجازات ----------
Route::get('/hr/leaves', [HrController::class, 'leaves'])->name('hr.leaves');
Route::get('/hr/leaves/create', [HrController::class, 'createLeave'])->name('hr.leaves.create');
Route::post('/hr/leaves', [HrController::class, 'storeLeave'])->name('hr.leaves.store');
Route::post('/hr/leaves/{leave}/approve', [HrController::class, 'approveLeave'])->name('hr.leaves.approve');
Route::post('/hr/leaves/{leave}/reject', [HrController::class, 'rejectLeave'])->name('hr.leaves.reject');

// ---------- الرواتب ----------
Route::get('/hr/payrolls', [HrController::class, 'payrolls'])->name('hr.payrolls');
Route::post('/hr/payrolls/generate', [HrController::class, 'generatePayrolls'])->name('hr.payrolls.generate');
Route::get('/hr/payrolls/{payroll}', [HrController::class, 'showPayroll'])->name('hr.payrolls.show');
Route::post('/hr/payrolls/{payroll}/pay', [HrController::class, 'payPayroll'])->name('hr.payrolls.pay');
