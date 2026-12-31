<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\Registration;
use App\Services\BranchApprovalNotificationService;
use App\Services\EventManagementService;
use App\Services\EventTimezoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class BranchDashboardController extends Controller
{
    public function index(
        Request $request,
        EventManagementService $management,
        EventTimezoneService $timezones,
        BranchApprovalNotificationService $notifications
    ): View {
        $user = $request->user();
        $membership = $user->branchMemberships()
            ->with('branch')
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))
            ->orderByDesc('is_lead')
            ->orderBy('branch_id')
            ->first();
        $branch = $membership?->branch;
        $branchId = $branch?->id;
        $isKetua = $management->canReviewBranchEvents($user) && (bool) $membership?->is_lead;

        $eventStats = [
            'total' => 0,
            'draft' => 0,
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
        ];
        $upcomingEvents = collect();
        $pendingApprovals = collect();
        $approvalNotifications = collect();
        $unreadApprovalNotificationCount = 0;
        $branchReports = collect();
        $registrationStats = [
            'total_registrations' => 0,
            'confirmed_registrations' => 0,
        ];
        $attendanceStats = [
            'total_attended' => 0,
            'attendance_rate' => 0,
        ];

        if ($branchId !== null) {
            if ($isKetua) {
                $approvalNotifications = $notifications->forBranch($user, $branchId);
                $unreadApprovalNotificationCount = $approvalNotifications->whereNull('read_at')->count();
            }

            $events = Event::query()->where('branch_id', $branchId);
            $eventStats['total'] = (clone $events)->count();
            $eventStats['draft'] = (clone $events)->where('status', 'draft')->count();
            $eventStats['pending'] = $management->applyCurrentSubmission(clone $events)->count();
            $eventStats['approved'] = (clone $events)->where('approval_status', 'approved')->count();
            $eventStats['rejected'] = (clone $events)->where('approval_status', 'rejected')->count();

            $pendingApprovals = $management->applyCurrentSubmission(clone $events)
                ->with([
                    'creator:id,name',
                    'approvals' => fn ($query) => $query->with('reviewer:id,name')->orderByDesc('id')->limit(1),
                ])
                ->latest('created_at')
                ->limit(15)
                ->get();

            $upcomingEvents = (clone $events)
                ->where('approval_status', 'approved')
                ->whereIn('status', ['published', 'ongoing'])
                ->where('start_datetime', '>=', $timezones->nowUtc())
                ->orderBy('start_datetime')
                ->limit(10)
                ->get();

            $branchReports = (clone $events)->latest('created_at')->limit(15)->get();

            $registrations = Registration::query()
                ->whereHas('event', fn ($query) => $query->where('branch_id', $branchId));
            $registrationStats['total_registrations'] = (clone $registrations)->count();
            $registrationStats['confirmed_registrations'] = (clone $registrations)
                ->where('status', 'confirmed')
                ->count();

            $attendanceStats['total_attended'] = Attendance::query()
                ->whereHas('ticket.registration.event', fn ($query) => $query->where('branch_id', $branchId))
                ->count();
            if ($registrationStats['total_registrations'] > 0) {
                $attendanceStats['attendance_rate'] = round(
                    ($attendanceStats['total_attended'] / $registrationStats['total_registrations']) * 100,
                    1
                );
            }
        }

        return view('branch.dashboard', [
            'roleType' => $user->roles()->value('slug') ?? 'public',
            'isKetua' => $isKetua,
            'branch' => $branch,
            'eventStats' => $eventStats,
            'registrationStats' => $registrationStats,
            'attendanceStats' => $attendanceStats,
            'upcomingEvents' => $upcomingEvents,
            'pendingApprovals' => $pendingApprovals,
            'approvalNotifications' => $approvalNotifications,
            'unreadApprovalNotificationCount' => $unreadApprovalNotificationCount,
            'branchReports' => $branchReports,
            'eventTimezone' => $timezones,
        ]);
    }

    public function submitEvent(
        Request $request,
        int $id,
        EventManagementService $management,
        BranchApprovalNotificationService $notifications
    ): RedirectResponse {
        $user = $request->user();
        abort_unless(
            $user->is_active
                && $user->hasRole('iprmsa_branch_staff')
                && ! $user->hasRole(['iprmsa_ketua_staff', 'system_admin']),
            403,
            'Only active IPRMSA branch staff can submit events.'
        );

        DB::transaction(function () use ($user, $id, $management, $notifications): void {
            $event = Event::query()
                ->whereHas('branch', fn ($query) => $query
                    ->where('is_active', true)
                    ->whereHas('branchMembers', fn ($membership) => $membership
                        ->where('user_id', $user->id)
                        ->where('is_lead', false)))
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless((int) $event->created_by === (int) $user->id, 403);

            if (! $management->canSubmitEvent($user, $event)) {
                throw new ConflictHttpException('Only a new draft or a draft awaiting revisions can be submitted.');
            }

            $event->update(['approval_status' => 'pending']);
            $submission = $event->approvals()->create([
                'reviewed_by' => $user->id,
                'action' => 'submitted',
                'remarks' => null,
            ]);
            $notifications->notifySubmission($event, $submission);
        });

        return back()->with('status', 'Event submitted for branch head review.');
    }

    public function approveEvent(Request $request, int $id): RedirectResponse
    {
        $this->reviewEvent($request, $id, 'approved', null);

        return back()->with('status', 'Event approved successfully.');
    }

    public function rejectEvent(Request $request, int $id): RedirectResponse
    {
        $this->authorizeBranchHead($request);
        $this->reviewEvent($request, $id, 'rejected', $this->validatedRemarks($request));

        return back()->with('status', 'Event rejected successfully.');
    }

    public function requestRevision(Request $request, int $id): RedirectResponse
    {
        $this->authorizeBranchHead($request);
        $this->reviewEvent($request, $id, 'revision_requested', $this->validatedRemarks($request));

        return back()->with('status', 'Revision requested from the branch staff.');
    }

    private function reviewEvent(Request $request, int $id, string $action, ?string $remarks): void
    {
        $user = $request->user();

        $this->authorizeBranchHead($request);

        DB::transaction(function () use ($user, $id, $action, $remarks): void {
            $event = Event::query()
                ->whereHas('branch', fn ($branchQuery) => $branchQuery
                    ->where('is_active', true)
                    ->whereHas('branchMembers', fn ($membershipQuery) => $membershipQuery
                        ->where('user_id', $user->id)
                        ->where('is_lead', true)))
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($event->approval_status !== 'pending' || $event->status !== 'draft' || ! $this->hasCurrentSubmission($event)) {
                throw new ConflictHttpException('Only a currently submitted draft can be reviewed.');
            }

            $currentSubmission = $event->approvals()->orderByDesc('id')->first();

            abort_unless($event->created_by !== $user->id && $currentSubmission?->reviewed_by !== $user->id, 403);

            $event->update([
                'approval_status' => $action,
                'status' => $action === 'approved' ? 'published' : 'draft',
                'approved_by' => $action === 'approved' ? $user->id : null,
                'approved_at' => $action === 'approved' ? now() : null,
            ]);

            EventApproval::query()->create([
                'event_id' => $event->id,
                'reviewed_by' => $user->id,
                'action' => $action,
                'remarks' => $remarks,
            ]);
        });
    }

    private function hasCurrentSubmission(Event $event): bool
    {
        $submission = $event->approvals()->with('reviewer')->orderByDesc('id')->first();

        return $submission?->action === 'submitted'
            && $submission->reviewer?->is_active === true
            && $submission->reviewer?->hasRole('iprmsa_branch_staff') === true
            && ! $submission->reviewer->hasRole(['system_admin', 'iprmsa_ketua_staff'])
            && $submission->reviewer->branchMemberships()
                ->where('branch_id', $event->branch_id)
                ->where('is_lead', false)
                ->whereHas('branch', fn ($query) => $query->where('is_active', true))
                ->exists();
    }

    private function authorizeBranchHead(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user->is_active
                && $user->hasRole('iprmsa_ketua_staff')
                && ! $user->hasRole(['system_admin', 'iprmsa_branch_staff'])
                && $user->branchMemberships()
                    ->where('is_lead', true)
                    ->whereHas('branch', fn ($query) => $query->where('is_active', true))
                    ->exists(),
            403,
            'Only IPRMSA branch heads can approve or reject events.'
        );
    }

    private function validatedRemarks(Request $request): string
    {
        $validated = $request->validate([
            'remarks' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $remarks = trim($validated['remarks']);

        if (mb_strlen($remarks) < 10) {
            throw ValidationException::withMessages([
                'remarks' => 'Provide at least 10 non-whitespace characters for the review remarks.',
            ]);
        }

        return $remarks;
    }
}
