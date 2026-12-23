<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/events', function () {
    return view('public.events.index');
});

Route::get('/events/{id}', function ($id) {
    return view('public.events.show', ['id' => $id]);
});

Route::get('/login', function () {
    return view('auth.login');
})->name('login');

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
Route::middleware(['auth', 'role:system_admin'])->group(function () {
    Route::get('/admin/dashboard', function () {
        return view('admin.dashboard');
    })->name('admin.dashboard');
});

// IPRMSA Branch dashboard (Ketua Staff & Branch Staff, scoped by branch)
Route::middleware(['auth', 'role:iprmsa_ketua_staff,iprmsa_branch_staff', 'branch.scope'])->group(function () {
    Route::get('/branch/dashboard', function (Request $request) {
        $user = $request->user();
        $branchId = (int) $request->attributes->get('branch_id', $user->branchId());
        $branch = DB::table('iprmsa_branches')->where('id', $branchId)->first();
        $isLead = $user->isBranchLead($branchId);

        return view('branch.dashboard', [
            'user' => $user,
            'branch' => $branch,
            'branchId' => $branchId,
            'isLead' => $isLead,
        ]);
    })->name('branch.dashboard');
});