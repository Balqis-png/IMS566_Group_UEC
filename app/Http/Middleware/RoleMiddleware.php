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
            return redirect('/login');
        }

        if (! in_array($user->user_type, $roles, true)) {
            abort(403, 'Anda tidak mempunyai kebenaran untuk halaman ini.');
        }

        return $next($request);
    }
}
