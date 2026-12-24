<?php
use App\Http\Controllers\Auth\StaffLoginController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Branch\BranchDashboardController;
use App\Http\Controllers\StudentStaffDashboardController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/events', function () {
    return view('public.events.index');
});

Route::get('/events/{id}', function ($id) {
    return view('public.events.show', ['id' => $id]);
});

Route::get('/login', [StaffLoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [StaffLoginController::class, 'login'])->name('login.attempt');

Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    })->name('logout');

    // Existing student & staff dashboard (kept intact)
    Route::get('/dashboard', function (Request $request) {
        return view('dashboard', ['user' => $request->user()]);
    })->name('dashboard');
});

// System Admin dashboard
Route::middleware(['auth', 'role:system_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])
            ->name('dashboard');
        Route::post('/settings', [AdminDashboardController::class, 'updateSettings'])->name('settings.update');
    });

// IPRMSA Branch dashboard (Ketua Staff & Branch Staff, scoped by branch)
Route::middleware(['auth', 'role:iprmsa_ketua_staff,iprmsa_branch_staff'])
    ->prefix('branch')
    ->name('branch.')
    ->group(function () {
        Route::get('/dashboard', [BranchDashboardController::class, 'index'])->name('dashboard');
        Route::post('/events/{id}/approve', [BranchDashboardController::class, 'approveEvent'])->name('events.approve');
        Route::post('/events/{id}/reject', [BranchDashboardController::class, 'rejectEvent'])->name('events.reject');
    });

// Student & Staff dashboard (Google OAuth UiTM accounts)
Route::middleware(['auth', 'role:uitm_student,uitm_staff'])
    ->group(function () {
        Route::get('/dashboard', [StudentStaffDashboardController::class, 'index'])->name('dashboard');
        Route::post('/events/{event}/save', [StudentStaffDashboardController::class, 'toggleSave'])->name('events.save');
    });