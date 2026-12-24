<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BranchDashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $roleSlug = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->value('roles.slug') ?? 'public';

        $isKetua = ($roleSlug === 'iprmsa_ketua_staff');

        // Get user's assigned branch
        $branchMember = Schema::hasTable('branch_members')
            ? DB::table('branch_members')
                ->join('iprmsa_branches', 'iprmsa_branches.id', '=', 'branch_members.branch_id')
                ->where('branch_members.user_id', $user->id)
                ->select('iprmsa_branches.id', 'iprmsa_branches.name', 'branch_members.is_lead')
                ->first()
            : null;

        $branchId = $branchMember->id ?? null;

        // Branch Event Statistics
        $eventStats = [
            'total' => 0,
            'draft' => 0,
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
        ];

        $upcomingEvents = collect();
        $pendingApprovals = collect();
        $branchReports = collect();

        $hasEvents = Schema::hasTable('events');
        $hasBranchCol = $hasEvents && Schema::hasColumn('events', 'branch_id');
        $hasStatusCol = $hasEvents && Schema::hasColumn('events', 'status');
        $hasStartCol = $hasEvents && Schema::hasColumn('events', 'start_date');

        if ($hasEvents && $branchId) {
            $baseQuery = DB::table('events');
            if ($hasBranchCol) {
                $baseQuery->where('branch_id', $branchId);
            }

            $eventStats['total'] = (clone $baseQuery)->count();

            if ($hasStatusCol) {
                $counts = (clone $baseQuery)
                    ->select('status', DB::raw('COUNT(*) as total'))
                    ->groupBy('status')
                    ->pluck('total', 'status');

                foreach (['draft', 'pending', 'approved', 'rejected'] as $status) {
                    $eventStats[$status] = (int) ($counts[$status] ?? 0);
                }

                // Pending approvals list
                $pendingApprovals = (clone $baseQuery)
                    ->where('status', 'pending')
                    ->orderByDesc('id')
                    ->limit(15)
                    ->get();
            }

            // Upcoming events
            $upcomingQuery = clone $baseQuery;
            if ($hasStartCol) {
                $upcomingQuery->whereDate('start_date', '>=', now()->toDateString())
                    ->orderBy('start_date');
            } else {
                $upcomingQuery->orderByDesc('id');
            }
            if ($hasStatusCol) {
                $upcomingQuery->where('status', 'approved');
            }
            $upcomingEvents = $upcomingQuery->limit(10)->get();

            // Recent branch reports / all branch events
            $branchReports = (clone $baseQuery)->orderByDesc('id')->limit(15)->get();
        }

        // Registration & Attendance Statistics
        $registrationStats = [
            'total_registrations' => 0,
            'confirmed_registrations' => 0,
        ];

        $attendanceStats = [
            'total_attended' => 0,
            'attendance_rate' => 0,
        ];

        $regTable = Schema::hasTable('event_registrations')
            ? 'event_registrations'
            : (Schema::hasTable('registrations') ? 'registrations' : null);

        if ($regTable && $hasEvents && $branchId) {
            $regQuery = DB::table($regTable);
            if ($hasBranchCol && Schema::hasColumn($regTable, 'event_id')) {
                $regQuery->join('events', 'events.id', '=', "{$regTable}.event_id")
                    ->where('events.branch_id', $branchId);
            }

            $registrationStats['total_registrations'] = (clone $regQuery)->count();

            if (Schema::hasColumn($regTable, 'status')) {
                $registrationStats['confirmed_registrations'] = (clone $regQuery)
                    ->where("{$regTable}.status", 'confirmed')
                    ->count();
            } else {
                $registrationStats['confirmed_registrations'] = $registrationStats['total_registrations'];
            }

            if (Schema::hasColumn($regTable, 'attended')) {
                $attendanceStats['total_attended'] = (clone $regQuery)
                    ->where("{$regTable}.attended", 1)
                    ->count();
            } elseif (Schema::hasColumn($regTable, 'attendance_status')) {
                $attendanceStats['total_attended'] = (clone $regQuery)
                    ->where("{$regTable}.attendance_status", 'present')
                    ->count();
            }

            if ($registrationStats['total_registrations'] > 0) {
                $attendanceStats['attendance_rate'] = round(
                    ($attendanceStats['total_attended'] / $registrationStats['total_registrations']) * 100,
                    1
                );
            }
        }

        return view('branch.dashboard', [
            'roleType' => $roleSlug,
            'isKetua' => $isKetua,
            'branch' => $branchMember,
            'eventStats' => $eventStats,
            'registrationStats' => $registrationStats,
            'attendanceStats' => $attendanceStats,
            'upcomingEvents' => $upcomingEvents,
            'pendingApprovals' => $pendingApprovals,
            'branchReports' => $branchReports,
        ]);
    }

    public function approveEvent(int $id)
    {
        $this->authorizeKetua();

        if (Schema::hasTable('events') && Schema::hasColumn('events', 'status')) {
            DB::table('events')->where('id', $id)->update([
                'status' => 'approved',
                'updated_at' => now(),
            ]);
        }

        return back()->with('status', 'Event approved successfully.');
    }

    public function rejectEvent(int $id)
    {
        $this->authorizeKetua();

        if (Schema::hasTable('events') && Schema::hasColumn('events', 'status')) {
            DB::table('events')->where('id', $id)->update([
                'status' => 'rejected',
                'updated_at' => now(),
            ]);
        }

        return back()->with('status', 'Event rejected successfully.');
    }

    private function authorizeKetua(): void
    {
        $user = auth()->user();
        $roleSlug = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->value('roles.slug');

        abort_if($roleSlug !== 'iprmsa_ketua_staff', 403, 'Only IPRMSA Ketua Staff can approve or reject events.');
    }
}