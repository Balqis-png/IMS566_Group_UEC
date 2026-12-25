<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\IprmsaBranch;
use App\Models\Registration;
use App\Models\User;
use App\Services\EventManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(EventManagementService $management): View
    {
        $user = auth()->user();

        $roleSlug = $user->roles()->value('slug') ?? 'public';

        $stats = [
            'total_users' => User::query()->count(),
            'total_branches' => IprmsaBranch::query()->count(),
            'total_events' => Event::query()->count(),
            'total_registrations' => Registration::query()->count(),
        ];

        $eventsOverview = [
            'draft' => Event::query()->where('status', 'draft')->count(),
            'pending' => $management->applyCurrentSubmission(Event::query())->count(),
            'approved' => Event::query()->where('approval_status', 'approved')->count(),
            'rejected' => Event::query()->where('approval_status', 'rejected')->count(),
        ];

        $branches = IprmsaBranch::query()
            ->select(['id', 'name', 'code', 'is_active'])
            ->orderBy('name')
            ->get();

        $recentEvents = Event::query()->latest('created_at')->limit(8)->get();

        $settings = [
            'app_name' => config('app.name', 'UEC'),
            'google_oauth_enabled' => (bool) config('services.google.client_id'),
            'maintenance_mode' => app()->isDownForMaintenance(),
        ];

        return view('admin.dashboard', [
            'roleType' => $roleSlug,
            'stats' => $stats,
            'eventsOverview' => $eventsOverview,
            'branches' => $branches,
            'recentEvents' => $recentEvents,
            'settings' => $settings,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:120'],
        ]);

        // Store in cache until a dedicated settings table is configured
        cache()->put('uec.admin.app_name', $validated['app_name']);

        return back()->with('status', 'System settings updated successfully.');
    }
}
