<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\StaffLoginController;
use App\Http\Controllers\Branch\BranchDashboardController;
use App\Http\Controllers\Branch\BranchNotificationController;
use App\Http\Controllers\Branch\EventSubmissionController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\EventAttendanceController;
use App\Http\Controllers\EventImageController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\GoogleCalendarConnectionController;
use App\Http\Controllers\Management\EventManagementController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\ReportingController;
use App\Http\Controllers\StudentStaffDashboardController;
use App\Http\Controllers\TicketController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicEventController::class, 'home'])->name('home');

Route::get('/events', [PublicEventController::class, 'index'])->name('events.index');

Route::get('/events/{id}', [PublicEventController::class, 'show'])
    ->whereNumber('id')
    ->name('events.show');

Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
Route::get('/calendar/events', [CalendarController::class, 'events'])->name('calendar.events');
Route::get('/calendar/events/{id}.ics', [CalendarController::class, 'exportIcs'])
    ->whereNumber('id')
    ->name('calendar.events.ics');

Route::post('/events/{id}/registrations', [EventRegistrationController::class, 'store'])
    ->whereNumber('id')
    ->name('events.registrations.store');

Route::middleware('guest')->get('/guest/ticket', [TicketController::class, 'showGuest'])
    ->name('tickets.guest.show');

Route::get('/event-images/{eventImage}', [EventImageController::class, 'show'])
    ->whereNumber('eventImage')
    ->name('event-images.show');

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
});

// System Admin dashboard
Route::middleware(['auth', 'role:system_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])
            ->name('dashboard');
        Route::get('/reports', [ReportingController::class, 'adminIndex'])->name('reports.index');
        Route::get('/reports/pdf', [ReportingController::class, 'adminPdf'])->name('reports.pdf');
        Route::get('/reports/events/{event}.pdf', [ReportingController::class, 'adminEventPdf'])
            ->whereNumber('event')->name('reports.events.pdf');
        Route::get('/events', [EventManagementController::class, 'adminIndex'])->name('events.index');
        Route::get('/events/{id}/registrations', [EventRegistrationController::class, 'adminIndex'])
            ->whereNumber('id')
            ->name('events.registrations.index');
        Route::get('/events/{id}/attendance', [EventAttendanceController::class, 'adminIndex'])
            ->whereNumber('id')
            ->name('events.attendance.index');
        Route::get('/events/{id}', [EventManagementController::class, 'adminShow'])->whereNumber('id')->name('events.show');
        Route::post('/settings', [AdminDashboardController::class, 'updateSettings'])->name('settings.update');
    });

// IPRMSA Branch dashboard (Ketua Staff & Branch Staff, scoped by branch)
Route::middleware(['auth', 'role:iprmsa_ketua_staff,iprmsa_branch_staff', 'branch.scope'])
    ->prefix('branch')
    ->name('branch.')
    ->group(function () {
        Route::get('/dashboard', [BranchDashboardController::class, 'index'])->name('dashboard');
        Route::post('/notifications/{notification}/open', [BranchNotificationController::class, 'open'])
            ->whereNumber('notification')
            ->name('notifications.open');
        Route::post('/notifications/{notification}/read', [BranchNotificationController::class, 'markRead'])
            ->whereNumber('notification')
            ->name('notifications.read');
        Route::get('/reports', [ReportingController::class, 'branchIndex'])->name('reports.index');
        Route::get('/reports/pdf', [ReportingController::class, 'branchPdf'])->name('reports.pdf');
        Route::get('/reports/events/{event}.pdf', [ReportingController::class, 'branchEventPdf'])
            ->whereNumber('event')->name('reports.events.pdf');
        Route::get('/events', [EventManagementController::class, 'branchIndex'])->name('events.index');
        Route::get('/events/{id}/registrations', [EventRegistrationController::class, 'branchIndex'])
            ->whereNumber('id')
            ->name('events.registrations.index');
        Route::get('/events/{id}/attendance', [EventAttendanceController::class, 'branchIndex'])
            ->whereNumber('id')
            ->name('events.attendance.index');
        Route::get('/events/{id}/attendance/scanner', [EventAttendanceController::class, 'scanner'])
            ->whereNumber('id')
            ->name('events.attendance.scanner');
        Route::post('/events/{id}/attendance/scan', [EventAttendanceController::class, 'scan'])
            ->whereNumber('id')
            ->middleware('throttle:30,1')
            ->name('events.attendance.scan');
        Route::post('/events/{id}/attendance/manual/{registration}', [EventAttendanceController::class, 'manual'])
            ->whereNumber(['id', 'registration'])
            ->middleware('throttle:60,1')
            ->name('events.attendance.manual');
        Route::get('/events/create', [EventSubmissionController::class, 'create'])->name('events.create');
        Route::get('/events/{id}', [EventManagementController::class, 'branchShow'])->whereNumber('id')->name('events.show');
        Route::get('/events/{id}/edit', [EventSubmissionController::class, 'edit'])->whereNumber('id')->name('events.edit');
        Route::put('/events/{id}', [EventSubmissionController::class, 'update'])->whereNumber('id')->name('events.update');
        Route::delete('/events/{id}', [EventSubmissionController::class, 'destroy'])->whereNumber('id')->name('events.destroy');
        Route::post('/events', [EventSubmissionController::class, 'store'])->name('events.store');
        Route::post('/events/{id}/submit', [BranchDashboardController::class, 'submitEvent'])->name('events.submit');
        Route::post('/events/{id}/approve', [BranchDashboardController::class, 'approveEvent'])->name('events.approve');
        Route::post('/events/{id}/reject', [BranchDashboardController::class, 'rejectEvent'])->name('events.reject');
        Route::post('/events/{id}/request-revision', [BranchDashboardController::class, 'requestRevision'])->name('events.revision');
    });

// Student & Staff dashboard (Google OAuth UiTM accounts)
Route::middleware(['auth', 'role:uitm_student,uitm_staff'])
    ->group(function () {
        Route::get('/calendar/google/connect', [GoogleCalendarConnectionController::class, 'redirect'])->name('calendar.google.redirect');
        Route::get('/calendar/google/callback', [GoogleCalendarConnectionController::class, 'callback'])->name('calendar.google.callback');
        Route::post('/calendar/google/disconnect', [GoogleCalendarConnectionController::class, 'disconnect'])->name('calendar.google.disconnect');
        Route::post('/calendar/google/events/{id}/sync', [GoogleCalendarConnectionController::class, 'sync'])
            ->whereNumber('id')
            ->middleware('throttle:30,1')
            ->name('calendar.google.sync');
        Route::get('/dashboard', [StudentStaffDashboardController::class, 'index'])->name('dashboard');
        Route::get('/my/registrations', [EventRegistrationController::class, 'index'])->name('registrations.index');
        Route::get('/my/registrations/{registration}/edit', [EventRegistrationController::class, 'edit'])
            ->whereNumber('registration')
            ->name('registrations.edit');
        Route::put('/my/registrations/{registration}', [EventRegistrationController::class, 'update'])
            ->whereNumber('registration')
            ->name('registrations.update');
        Route::post('/my/registrations/{registration}/cancel', [EventRegistrationController::class, 'cancel'])
            ->whereNumber('registration')
            ->name('registrations.cancel');
        Route::get('/my/registrations/{registration}/ticket', [TicketController::class, 'showParticipant'])
            ->whereNumber('registration')
            ->name('tickets.participant.show');
        Route::post('/my/registrations/{registration}/ticket', [TicketController::class, 'issueParticipant'])
            ->whereNumber('registration')
            ->name('tickets.participant.issue');
        Route::post('/events/{event}/save', [StudentStaffDashboardController::class, 'toggleSave'])->name('events.save');
    });
