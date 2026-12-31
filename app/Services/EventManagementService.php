<?php

namespace App\Services;

use App\EventVisibility;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventApproval;
use App\Models\IprmsaBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventManagementService
{
    public function __construct(private EventTimezoneService $timezones) {}

    /**
     * @return array{branch: IprmsaBranch, events: Builder<Event>}
     */
    public function branchListing(User $user): array
    {
        abort_unless(
            $user->is_active
                && ! $user->hasRole('system_admin')
                && $user->hasRole(['iprmsa_branch_staff', 'iprmsa_ketua_staff']),
            403
        );

        $membership = $user->branchMemberships()
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
            ->with('branch.state')
            ->orderByDesc('is_lead')
            ->orderBy('branch_id')
            ->first();

        abort_unless($membership?->branch !== null, 403);

        return [
            'branch' => $membership->branch,
            'events' => Event::query()->where('branch_id', $membership->branch_id),
        ];
    }

    /**
     * @return Builder<Event>
     */
    public function globalListing(User $user): Builder
    {
        abort_unless($user->is_active && $user->hasRole('system_admin'), 403);

        return Event::query();
    }

    public function canCreateEvent(User $user): bool
    {
        return $this->canCreateAsBranchStaff($user) || $this->canCreateAsBranchHead($user);
    }

    public function canDirectPublishEvents(User $user): bool
    {
        return $this->canCreateAsBranchHead($user);
    }

    public function organizerBranch(User $user): IprmsaBranch
    {
        abort_unless($this->canCreateEvent($user), 403);
        $isLead = $this->canDirectPublishEvents($user);

        $membership = $user->branchMemberships()
            ->where('is_lead', $isLead)
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
            ->with('branch.state')
            ->first();

        abort_unless($membership?->branch !== null, 403);

        return $membership->branch;
    }

    public function canManageEvent(User $user, Event $event): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->hasRole('system_admin')) {
            return true;
        }

        return $user->hasRole(['iprmsa_branch_staff', 'iprmsa_ketua_staff'])
            && $user->branchMemberships()
                ->where('branch_id', $event->branch_id)
                ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                ->exists();
    }

    public function canEditEvent(User $user, Event $event): bool
    {
        return $this->isAuthorizedEventEditor($user, $event)
            && $this->isEditableEventState($event);
    }

    public function isAuthorizedEventEditor(User $user, Event $event): bool
    {
        if ($this->canCreateAsBranchStaff($user)) {
            return (int) $event->created_by === (int) $user->id
                && $user->branchMemberships()
                    ->where('branch_id', $event->branch_id)
                    ->where('is_lead', false)
                    ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                    ->exists();
        }

        return $this->canCreateAsBranchHead($user)
            && $user->branchMemberships()
                ->where('branch_id', $event->branch_id)
                ->where('is_lead', true)
                ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                ->exists();
    }

    public function canReviewBranchEvents(User $user): bool
    {
        return $user->is_active
            && $user->hasRole('iprmsa_ketua_staff')
            && ! $user->hasRole(['system_admin', 'iprmsa_branch_staff'])
            && $user->branchMemberships()
                ->where('is_lead', true)
                ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                ->exists();
    }

    public function canReviewEvent(User $user, Event $event): bool
    {
        if (! $this->canReviewBranchEvents($user)
            || ! $user->branchMemberships()
                ->where('branch_id', $event->branch_id)
                ->where('is_lead', true)
                ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true))
                ->exists()
            || $event->status !== 'draft'
            || $event->approval_status !== 'pending'
            || (int) $event->created_by === (int) $user->id) {
            return false;
        }

        $latestApproval = $this->latestApproval($event);

        return $latestApproval?->action === 'submitted'
            && (int) $latestApproval->reviewed_by !== (int) $user->id
            && $this->hasValidCurrentSubmission($event);
    }

    public function canSubmitEvent(User $user, Event $event): bool
    {
        if (! $this->canCreateAsBranchStaff($user)
            || ! $this->isAuthorizedEventEditor($user, $event)
            || $event->status !== 'draft') {
            return false;
        }

        $latestAction = $this->latestApprovalAction($event);

        return ($event->approval_status === 'pending' && $latestAction === null)
            || ($event->approval_status === 'revision_requested' && $latestAction === 'revision_requested')
            || ($event->approval_status === 'pending'
                && $latestAction === 'approved'
                && $this->hasMaterialEditMarker($event, 'approved'))
            || ($event->approval_status === 'rejected'
                && $latestAction === 'rejected'
                && $this->hasMaterialEditMarker($event, 'rejected'));
    }

    public function workflowState(Event $event): string
    {
        $latestAction = $this->latestApprovalAction($event);

        return match ($event->approval_status) {
            'approved' => 'Approved / Published',
            'rejected' => $this->hasRejectedEditAwaitingSubmission($event)
                ? 'Awaiting Resubmission'
                : 'Rejected',
            'revision_requested' => 'Revision Requested',
            'pending' => $event->status !== 'draft'
                ? 'No Active Review'
                : ($this->hasApprovedEditAwaitingSubmission($event)
                    ? 'Awaiting Resubmission'
                    : ($this->hasValidCurrentSubmission($event)
                        ? 'Pending Review'
                        : ($latestAction === null ? 'Unsubmitted Draft' : 'Submission Needs Attention'))),
            default => 'No Review State',
        };
    }

    public function canDeleteEvent(User $user, Event $event): bool
    {
        return $this->isAuthorizedEventEditor($user, $event)
            && $this->isUnsubmittedDraft($event)
            && ! $this->hasParticipantActivity($event);
    }

    public function isUnsubmittedDraft(Event $event): bool
    {
        return $event->status === 'draft'
            && $event->approval_status === 'pending'
            && ! $event->approvals()->exists();
    }

    public function hasParticipantActivity(Event $event): bool
    {
        return $event->registrations()->exists()
            || $event->feedback()->exists()
            || $event->bookmarks()->exists()
            || $event->calendarSyncs()->exists();
    }

    public function hasApprovedEditAwaitingSubmission(Event $event): bool
    {
        if ($event->status !== 'draft' || $event->approval_status !== 'pending') {
            return false;
        }

        return $this->latestApprovalAction($event) === 'approved'
            && $this->hasMaterialEditMarker($event, 'approved');
    }

    public function hasRejectedEditAwaitingSubmission(Event $event): bool
    {
        if ($event->status !== 'draft' || $event->approval_status !== 'rejected') {
            return false;
        }

        return $this->latestApprovalAction($event) === 'rejected'
            && $this->hasMaterialEditMarker($event, 'rejected');
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function applyFilters(Builder $query, array $filters, bool $allowBranchFilter): Builder
    {
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $query->where(function (Builder $search) use ($term): void {
                $search->where('title', 'like', "%{$term}%")
                    ->orWhere('venue', 'like', "%{$term}%");
            });
        }

        foreach (['category_id', 'status', 'approval_status', 'visibility'] as $filter) {
            if (filled($filters[$filter] ?? null)) {
                $query->where($filter, $filters[$filter]);
            }
        }

        if ($allowBranchFilter && filled($filters['branch_id'] ?? null)) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->where('start_datetime', '>=', $this->timezones->malaysiaDateStartAsUtc($filters['date_from']));
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->where('start_datetime', '<', $this->timezones->malaysiaDateEndExclusiveAsUtc($filters['date_to']));
        }

        $workflowStatus = $filters['workflow_status'] ?? null;

        if ($workflowStatus === 'awaiting_review') {
            $this->applyCurrentSubmission($query);
        } elseif ($workflowStatus === 'unsubmitted') {
            $query->where('status', 'draft')
                ->where('approval_status', 'pending')
                ->whereDoesntHave('approvals');
        } elseif ($workflowStatus !== null) {
            $query->where('approval_status', $workflowStatus);
        }

        return $query;
    }

    private function isEditableEventState(Event $event): bool
    {
        if ($this->hasParticipantActivity($event)) {
            return false;
        }

        $latestAction = $this->latestApprovalAction($event);

        if ($event->status === 'draft') {
            return match ($event->approval_status) {
                'pending' => $latestAction === null
                    || ($latestAction === 'approved' && $this->hasMaterialEditMarker($event, 'approved')),
                'rejected' => $latestAction === 'rejected',
                'revision_requested' => $latestAction === 'revision_requested',
                default => false,
            };
        }

        return $event->status === 'published'
            && $event->approval_status === 'approved'
            && $event->start_datetime?->isAfter($this->timezones->nowUtc()) === true;
    }

    private function canCreateAsBranchStaff(User $user): bool
    {
        return $this->hasExclusiveBranchRoleAndMembership($user, 'iprmsa_branch_staff', false);
    }

    private function canCreateAsBranchHead(User $user): bool
    {
        return $this->hasExclusiveBranchRoleAndMembership($user, 'iprmsa_ketua_staff', true);
    }

    private function hasExclusiveBranchRoleAndMembership(User $user, string $role, bool $isLead): bool
    {
        if (! $user->is_active
            || ! $user->hasRole($role)
            || $user->hasRole(['system_admin', $role === 'iprmsa_branch_staff' ? 'iprmsa_ketua_staff' : 'iprmsa_branch_staff'])) {
            return false;
        }

        $activeMemberships = $user->branchMemberships()
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('is_active', true));

        return (clone $activeMemberships)->count() === 1
            && $activeMemberships->where('is_lead', $isLead)->exists();
    }

    private function hasMaterialEditMarker(Event $event, string $workflowStatus): bool
    {
        $latestAudit = AuditLog::query()
            ->where('auditable_type', Event::class)
            ->where('auditable_id', $event->id)
            ->latest('id')
            ->first();

        return $latestAudit?->action === 'event.material_updated'
            && ($latestAudit->new_values['workflow_reopened_from'] ?? null) === $workflowStatus;
    }

    private function latestApprovalAction(Event $event): ?string
    {
        return $this->latestApproval($event)?->action;
    }

    private function latestApproval(Event $event): ?EventApproval
    {
        if ($event->relationLoaded('approvals')) {
            $latest = $event->approvals->sortByDesc('id')->first();

            return $latest instanceof EventApproval ? $latest : null;
        }

        return $event->approvals()->latest('id')->first();
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function applyCurrentSubmission(Builder $query): Builder
    {
        $query->where('events.status', 'draft')
            ->where('events.approval_status', 'pending')
            ->whereHas('approvals', function (Builder $approvals): void {
                $approvals->where('action', 'submitted')
                    ->whereRaw('event_approvals.id = (select max(latest_approval.id) from event_approvals as latest_approval where latest_approval.event_id = event_approvals.event_id)')
                    ->whereHas('reviewer', function (Builder $reviewer): void {
                        $reviewer->where('users.is_active', true)
                            ->whereHas('roles', fn (Builder $roles): Builder => $roles->where('slug', 'iprmsa_branch_staff'))
                            ->whereDoesntHave('roles', fn (Builder $roles): Builder => $roles->whereIn('slug', ['system_admin', 'iprmsa_ketua_staff']))
                            ->whereHas('branchMemberships', function (Builder $membership): void {
                                $membership->whereColumn('branch_members.branch_id', 'events.branch_id')
                                    ->where('is_lead', false)
                                    ->whereHas('branch', fn (Builder $branch): Builder => $branch->where('is_active', true));
                            });
                    });
            });

        return $query;
    }

    public function hasValidCurrentSubmission(Event $event): bool
    {
        $submission = $event->approvals->sortByDesc('id')->first();
        $submitter = $submission?->reviewer;
        $roleSlugs = $submitter?->roles->pluck('slug')->all() ?? [];

        if ($submission?->action !== 'submitted'
            || ! $submitter?->is_active
            || ! in_array('iprmsa_branch_staff', $roleSlugs, true)
            || array_intersect(['system_admin', 'iprmsa_ketua_staff'], $roleSlugs) !== []) {
            return false;
        }

        return $submitter->branchMemberships->contains(fn ($membership): bool => (int) $membership->branch_id === (int) $event->branch_id
                && ! $membership->is_lead
                && $membership->branch?->is_active === true
        );
    }

    /**
     * @param  Builder<Event>  $authorizedQuery
     * @return array{total: int, draft: int, pending: int, approved: int, rejected: int, revision_requested: int, cancelled: int}
     */
    public function summary(Builder $authorizedQuery): array
    {
        $base = clone $authorizedQuery;

        return [
            'total' => (clone $base)->count(),
            'draft' => (clone $base)->where('status', 'draft')->count(),
            'pending' => $this->applyCurrentSubmission(clone $base)->count(),
            'approved' => (clone $base)->where('approval_status', 'approved')->count(),
            'rejected' => (clone $base)->where('approval_status', 'rejected')->count(),
            'revision_requested' => (clone $base)->where('approval_status', 'revision_requested')->count(),
            'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
        ];
    }

    public function validateFilters(array $filters, bool $allowBranchFilter): array
    {
        if (! $allowBranchFilter && array_key_exists('branch_id', $filters)) {
            throw ValidationException::withMessages(['branch_id' => 'Branch filtering is only available to system administrators.']);
        }

        return validator($filters, [
            'q' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', 'exists:event_categories,id'],
            'status' => ['nullable', 'in:draft,published,ongoing,completed,cancelled'],
            'approval_status' => ['nullable', 'in:pending,approved,rejected,revision_requested'],
            'visibility' => ['nullable', Rule::in(array_column(EventVisibility::cases(), 'value'))],
            'workflow_status' => ['nullable', 'in:unsubmitted,awaiting_review,approved,rejected,revision_requested'],
            'branch_id' => $allowBranchFilter ? ['nullable', 'integer', 'exists:iprmsa_branches,id'] : ['prohibited'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ])->validate();
    }
}
