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

        abort_unless($user->is_active, 403, 'This account is inactive.');

        // Normalize comma-separated or variadic role slugs
        $allowedRoles = collect($roles)
            ->flatMap(fn (string $role) => explode(',', $role))
            ->map(fn (string $role) => trim($role))
            ->filter()
            ->values()
            ->all();

        if (! empty($allowedRoles) && $user->hasRole($allowedRoles)) {
            return $next($request);
        }

        abort(403, 'Unauthorized access.');
    }
}
