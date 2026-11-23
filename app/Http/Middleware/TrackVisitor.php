<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class TrackVisitor
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->cookie('qr_visitor') === null && $response instanceof Response) {
            $response->headers->setCookie(cookie(
                'qr_visitor',
                (string) Str::uuid(),
                (int) now()->diffInMinutes(now()->addYear()),
                path: '/',
                secure: $request->isSecure(),
                httpOnly: true,
                sameSite: 'lax',
            ));
        }

        return $response;
    }
}
