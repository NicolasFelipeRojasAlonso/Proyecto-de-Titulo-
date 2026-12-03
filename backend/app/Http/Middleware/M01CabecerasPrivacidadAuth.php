<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CP17: respuestas de autenticación e invitación/recuperación sin almacenamiento en caché.
 */
final class M01CabecerasPrivacidadAuth
{
    /** @var list<string> */
    private const PATRONES = [
        'api/auth/login',
        'api/auth/password',
        'api/auth/activaciones/*',
        'api/auth/recuperaciones',
        'api/auth/recuperaciones/*',
        'api/auth/recuperacion-asistida/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $this->esRutaSensible($request)) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    private function esRutaSensible(Request $request): bool
    {
        $path = $request->path();
        foreach (self::PATRONES as $patron) {
            $regex = '#^'.str_replace('\*', '.*', preg_quote($patron, '#')).'$#';
            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}