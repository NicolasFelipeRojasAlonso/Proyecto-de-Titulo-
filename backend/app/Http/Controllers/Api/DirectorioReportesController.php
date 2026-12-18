<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M13\ConsultarReporteCartolaSocioService;
use App\Services\M13\DescargarReporteCartolaSocioService;
use App\Services\M13\ReporteCartolaRevisionObsoletaException;
use App\Services\M13\SolicitarReporteCartolaDirectorioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DirectorioReportesController extends Controller
{
    public function storeCartolaSocio(
        Request $request,
        int $socioId,
        SolicitarReporteCartolaDirectorioService $solicitar,
    ): JsonResponse {
        try {
            $resultado = $solicitar->ejecutar(
                $request->user(),
                $socioId,
                $request->validate([
                    'tipo' => ['required', 'string'],
                    'anio' => ['required', 'integer', 'min:2000', 'max:2100'],
                    'secciones' => ['required', 'array', 'min:1'],
                    'secciones.*' => ['string'],
                    'revision_cartola' => ['nullable', 'string'],
                    'revision_cartola_aportes' => ['nullable', 'string'],
                    'revision_cartola_ayudas' => ['nullable', 'string'],
                    'mes' => ['nullable', 'integer', 'min:1', 'max:12'],
                    'bono_orden_id' => ['nullable', 'integer', 'min:1'],
                ]),
                $request->header('Idempotency-Key'),
            );
        } catch (ReporteCartolaRevisionObsoletaException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'CARTOLA_ACTUALIZADA',
                'revision_cartola' => $e->revisionCartola,
                'revision_cartola_aportes' => $e->revisionCartolaAportes,
                'revision_cartola_ayudas' => $e->revisionCartolaAyudas,
            ], 409);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }

        return response()->json(['data' => $resultado['data']], $resultado['status']);
    }

    public function show(string $reporteId, Request $request, ConsultarReporteCartolaSocioService $consultar): JsonResponse
    {
        return response()->json(['data' => $consultar->ejecutar($request->user(), $reporteId)]);
    }

    public function descarga(string $reporteId, Request $request, DescargarReporteCartolaSocioService $descargar)
    {
        try {
            $archivo = $descargar->ejecutar($request->user(), $reporteId);
        } catch (ReporteCartolaRevisionObsoletaException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'CARTOLA_ACTUALIZADA',
                'revision_cartola' => $e->revisionCartola,
                'revision_cartola_aportes' => $e->revisionCartolaAportes,
                'revision_cartola_ayudas' => $e->revisionCartolaAyudas,
            ], 409);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }

        return Storage::disk('local')->download($archivo['ruta'], $archivo['nombre'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}