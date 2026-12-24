<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Normalize comma-separated or variadic role slugs
        $allowedRoles = collect($roles)
            ->flatMap(fn (string $role) => explode(',', $role))
            ->map(fn (string $role) => trim($role))
            ->filter()
            ->values()
            ->all();

        // 1. Check assigned roles from user_roles / roles tables
        if (! empty($allowedRoles) && $user->hasRole($allowedRoles)) {
            return $next($request);
        }

        // 2. Temporary fallback to users.user_type for existing student/staff accounts
        if (! empty($allowedRoles) && in_array($user->user_type, $allowedRoles, true)) {
            return $next($request);
        }

        abort(403, 'Unauthorized access.');
    }
}