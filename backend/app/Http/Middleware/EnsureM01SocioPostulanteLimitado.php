<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureM01SocioPostulanteLimitado
{
    /** @var list<string> */
    private const RUTAS_PERMITIDAS = [
        'api/socio/incorporacion',
        'api/socio/comprobantes/incorporacion',
        'api/socio/notificaciones',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->esSocio()) {
            return $next($request);
        }

        $user->refresh();
        $user->loadMissing('socio');
        if ($user->socio !== null) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        foreach (self::RUTAS_PERMITIDAS as $permitida) {
            if ($path === $permitida || str_starts_with($path, $permitida.'/')) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'Acceso limitado hasta completar la incorporación.',
            'code' => 'M01_POSTULANTE_LIMITADO',
        ], 403);
    }
}