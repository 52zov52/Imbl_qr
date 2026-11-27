<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePasswordChanged
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password && ! $request->routeIs('admin.password.*', 'admin.logout')) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'error' => [
                        'code' => 'PASSWORD_CHANGE_REQUIRED',
                        'message' => 'Необходимо сменить пароль.',
                    ],
                ], 409);
            }

            return redirect()->route('admin.password.edit');
        }

        return $next($request);
    }
}
