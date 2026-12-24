<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminDashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $roleSlug = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->value('roles.slug') ?? 'public';

        $stats = [
            'total_users' => Schema::hasTable('users') ? DB::table('users')->count() : 0,
            'total_branches' => Schema::hasTable('iprmsa_branches') ? DB::table('iprmsa_branches')->count() : 0,
            'total_events' => Schema::hasTable('events') ? DB::table('events')->count() : 0,
            'total_registrations' => Schema::hasTable('event_registrations')
                ? DB::table('event_registrations')->count()
                : (Schema::hasTable('registrations') ? DB::table('registrations')->count() : 0),
        ];

        $eventsOverview = [
            'draft' => 0,
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
        ];

        if (Schema::hasTable('events') && Schema::hasColumn('events', 'status')) {
            $counts = DB::table('events')
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status');

            foreach (array_keys($eventsOverview) as $key) {
                $eventsOverview[$key] = (int) ($counts[$key] ?? 0);
            }
        }

        $branches = Schema::hasTable('iprmsa_branches')
            ? DB::table('iprmsa_branches')
                ->select('id', 'name', 'code', 'is_active')
                ->orderBy('name')
                ->get()
            : collect();

        $recentEvents = collect();
        if (Schema::hasTable('events')) {
            $query = DB::table('events');
            if (Schema::hasColumn('events', 'created_at')) {
                $query->orderByDesc('created_at');
            }
            $recentEvents = $query->limit(8)->get();
        }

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

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:120'],
        ]);

        // Store in cache until a dedicated settings table is configured
        cache()->put('uec.admin.app_name', $validated['app_name']);

        return back()->with('status', 'System settings updated successfully.');
    }
}