<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M07\CartolaRevisionObsoletaException;
use App\Services\M09\SaludPagoProyeccionService;
use App\Services\M10\CartolaDirectorioContextoService;
use App\Services\M10\CartolaSaludConsultaService;
use App\Services\M10\EntregarColillaPagoSaludService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioSocioCartolaController extends Controller
{
    public function resumen(
        Request $request,
        int $id,
        CartolaDirectorioContextoService $contexto,
        CartolaSaludConsultaService $cartola,
    ): JsonResponse {
        $socio = $contexto->obligarSocio($request->user(), $id);
        $anio = (int) $request->integer('anio', now()->year);

        return response()->json(['data' => $cartola->resumen($socio, $anio)]);
    }

    public function movimientos(
        Request $request,
        int $id,
        CartolaDirectorioContextoService $contexto,
        CartolaSaludConsultaService $cartola,
    ): JsonResponse {
        $socio = $contexto->obligarSocio($request->user(), $id);
        $contexto->obligarMovimiento($request->user(), $socio);

        $anio = (int) $request->integer('anio', now()->year);
        $seccion = $request->string('seccion', 'salud')->toString();
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));

        $mes = $request->has('mes') ? (int) $request->integer('mes') : null;
        $bonoOrdenId = $request->has('bono_orden_id') ? (int) $request->integer('bono_orden_id') : null;

        if ($seccion === 'ayudas') {
            return response()->json($cartola->ayudasBeneficio($socio, $anio, $page, $perPage, $mes, $bonoOrdenId));
        }
        if ($seccion !== 'salud') {
            return response()->json(['data' => [], 'meta' => ['total' => 0]]);
        }

        return response()->json($cartola->pagosSalud($socio, $anio, $page, $perPage));
    }

    public function movimientoDetalle(
        Request $request,
        int $id,
        string $movimientoId,
        CartolaDirectorioContextoService $contexto,
        CartolaSaludConsultaService $cartola,
    ): JsonResponse {
        $socio = $contexto->obligarSocio($request->user(), $id);
        $contexto->obligarMovimiento($request->user(), $socio);

        $detalle = $cartola->detalleSalud($socio, $movimientoId);
        if ($detalle === null) {
            $detalle = $cartola->detalleAyuda($socio, $movimientoId);
        }
        abort_if($detalle === null, 404);

        return response()->json(['data' => $detalle]);
    }

    public function recepcion(
        Request $request,
        int $id,
        string $movimientoId,
        CartolaDirectorioContextoService $contexto,
        CartolaSaludConsultaService $cartola,
        SaludPagoProyeccionService $pagoM09,
    ): JsonResponse {
        $socio = $contexto->obligarSocio($request->user(), $id);
        $contexto->obligarRecepcion($request->user(), $socio);

        $pago = $cartola->pagoPropio($socio, $movimientoId);
        abort_if($pago === null, 404);

        return response()->json(['data' => $pagoM09->recepcion($pago)]);
    }

    public function aportes(
        Request $request,
        int $id,
        CartolaDirectorioContextoService $contexto,
        AporteIndividualCartolaProyeccionService $aportes,
    ): JsonResponse {
        $socio = $contexto->obligarSocio($request->user(), $id);

        if (! $aportes->integracionDisponible()) {
            return response()->json([
                'data' => [],
                'meta' => ['estado' => 'INTEGRACION_DESHABILITADA', 'total' => 0],
            ], 503);
        }

        $anio = (int) $request->integer('anio', now()->year);
        $mes = $request->has('mes') ? (int) $request->integer('mes') : null;
        $estado = $request->string('estado')->toString() ?: null;
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $revision = $request->query('revision_cartola');
        $revision = is_string($revision) && $revision !== '' ? $revision : null;

        try {
            $payload = $aportes->listar($socio, $anio, $mes, $estado, $page, $perPage, $revision);
        } catch (CartolaRevisionObsoletaException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'CARTOLA_ACTUALIZADA',
                'revision_cartola' => $e->revisionActual,
            ], 409);
        }

        return response()->json($payload);
    }

    public function colilla(
        Request $request,
        int $id,
        string $movimientoId,
        CartolaDirectorioContextoService $contexto,
        EntregarColillaPagoSaludService $colilla,
    ) {
        $socio = $contexto->obligarSocio($request->user(), $id);
        $contexto->obligarColilla($request->user(), $socio);

        return $colilla->descargar($socio, $request->user(), $movimientoId);
    }
}