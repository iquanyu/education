<?php

use App\Http\Controllers\Admin\Operations\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin/directory.php';
require __DIR__.'/admin/student.php';
require __DIR__.'/admin/faculty.php';
require __DIR__.'/admin/catalog.php';
require __DIR__.'/admin/scheduling.php';
require __DIR__.'/admin/enrollment.php';
require __DIR__.'/admin/exams.php';
require __DIR__.'/admin/attendance.php';
require __DIR__.'/admin/billing.php';
require __DIR__.'/admin/communication.php';
require __DIR__.'/admin/operations.php';
require __DIR__.'/admin/finishing.php';
