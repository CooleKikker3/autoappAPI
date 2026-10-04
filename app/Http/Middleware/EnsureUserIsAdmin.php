<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Laat alleen een beheerder door. De app verbergt het beheerstabblad al voor
 * de anderen, maar dat is niets waard zonder deze controle: wie het API-token
 * heeft, kan het verzoek ook zelf sturen.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_admin) {
            throw new AccessDeniedHttpException('Hier heb je geen beheerdersrechten voor.');
        }

        return $next($request);
    }
}
