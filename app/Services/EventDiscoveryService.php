<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class EventDiscoveryService
{
    private const DISCOVERABLE_LIFECYCLE_STATUSES = ['published', 'ongoing', 'completed'];

    private const UITM_EMAIL_DOMAINS = ['student.uitm.edu.my', 'staff.uitm.edu.my'];

    private const PARTICIPANT_ROLE_SLUGS = ['uitm_student', 'uitm_staff'];

    private const MANAGEMENT_ROLE_SLUGS = ['system_admin', 'iprmsa_branch_staff', 'iprmsa_ketua_staff'];

    /**
     * @return Builder<Event>
     */
    public function queryFor(?User $viewer = null): Builder
    {
        return $this->applyTo(Event::query(), $viewer);
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function applyTo(Builder $query, ?User $viewer = null): Builder
    {
        return $query
            ->where('events.approval_status', 'approved')
            ->whereIn('events.status', self::DISCOVERABLE_LIFECYCLE_STATUSES)
            ->whereIn('events.visibility', $this->allowedVisibilityValues($viewer));
    }

    /**
     * @return array<int, string>
     */
    public function allowedVisibilityValues(?User $viewer = null): array
    {
        return $this->canDiscoverUitmOnly($viewer)
            ? ['public', 'uitm_only']
            : ['public'];
    }

    private function canDiscoverUitmOnly(?User $viewer): bool
    {
        if ($viewer === null || ! $viewer->is_active || $viewer->email_verified_at === null) {
            return false;
        }

        $viewer->loadMissing('roles');
        $assignedRoleSlugs = $viewer->roles->pluck('slug')->all();

        if (array_intersect(self::MANAGEMENT_ROLE_SLUGS, $assignedRoleSlugs) !== []) {
            return false;
        }

        if (array_intersect(self::PARTICIPANT_ROLE_SLUGS, $assignedRoleSlugs) === []) {
            return false;
        }

        return in_array(Str::afterLast(Str::lower($viewer->email), '@'), self::UITM_EMAIL_DOMAINS, true);
    }
}
