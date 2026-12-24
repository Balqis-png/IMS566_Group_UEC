<?php

namespace App\Http\Middleware;

use App\Models\Event;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BranchScopeMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $memberships = $user->branchMemberships()
            ->whereHas('branch', fn ($query) => $query->where('is_active', true))
            ->get();
        $branchIds = $memberships->pluck('branch_id')->map(fn ($branchId) => (int) $branchId)->all();

        if ($branchIds === []) {
            abort(403, 'No IPRMSA branch is assigned to this account.');
        }

        // If the route has a {branch} or {branchId} parameter, ensure it matches the user's branch
        $routeBranch = $request->route('branch') ?? $request->route('branchId');
        $targetBranchId = is_object($routeBranch) ? ($routeBranch->id ?? null) : $routeBranch;

        if ($targetBranchId !== null && ! in_array((int) $targetBranchId, $branchIds, true)) {
            abort(403, 'Access to another branch is not authorized.');
        }

        $eventId = $request->route('event') ?? $request->route('id');
        if ($eventId !== null) {
            Event::query()->whereIn('branch_id', $branchIds)->findOrFail($eventId);
        }

        $request->attributes->set('branch_ids', $branchIds);
        $request->attributes->set('branch_id', $branchIds[0]);

        return $next($request);
    }
}
