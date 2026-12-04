<?php

namespace App\Http\Middleware;

use App\Services\M01\M01SesionWebService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

final class EnsureM01SesionVigente
{
    public function __construct(
        private readonly M01SesionWebService $sesion,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            $relojHdr = $request->header('X-M01-Reloj-Prueba');
            if (is_string($relojHdr) && $relojHdr !== '') {
                $request->attributes->set('m01_reloj_prueba', Carbon::parse($relojHdr, 'UTC'));
            }
        }

        $marcas = $this->sesion->tieneMarcasSesionM01($request);
        $versionMarcada = $request->hasSession() && $request->session()->has(M01SesionWebService::KEY_AUTH_VERSION);
        if (! $marcas && ! $versionMarcada) {
            return $next($request);
        }

        $vigencia = $this->sesion->evaluarVigencia($request);
        if ($vigencia['expirada']) {
            $this->sesion->cerrar($request);
            $request->user()?->tokens()->delete();

            return response()->json([
                'message' => 'Sesión expirada.',
                'code' => 'M01_SESION_EXPIRADA',
                'motivo' => $vigencia['motivo'],
            ], 401);
        }

        $this->sesion->registrarActividadSiCorresponde($request);

        return $next($request);
    }
}