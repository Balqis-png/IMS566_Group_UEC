<?php

namespace App\Http\Middleware;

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

        // System Admin is allowed to view all branches
        if ($user->hasRole('system_admin')) {
            return $next($request);
        }

        $userBranchId = $user->branchId();

        if (! $userBranchId) {
            abort(403, 'No IPRMSA branch is assigned to this account.');
        }

        // If the route has a {branch} or {branchId} parameter, ensure it matches the user's branch
        $routeBranch = $request->route('branch') ?? $request->route('branchId');
        $targetBranchId = is_object($routeBranch) ? ($routeBranch->id ?? null) : $routeBranch;

        if ($targetBranchId !== null && (int) $targetBranchId !== (int) $userBranchId) {
            abort(403, 'Access to another branch is not authorized.');
        }

        $request->attributes->set('branch_id', $userBranchId);

        return $next($request);
    }
}