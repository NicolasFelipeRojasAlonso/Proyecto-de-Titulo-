<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M09\SaludPagoProyeccionService;
use App\Services\M10\CartolaSaludConsultaService;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M07\CartolaRevisionObsoletaException;
use App\Services\M10\EntregarColillaPagoSaludService;
use App\Services\M04\SaludCupoProyeccionService;
use App\Services\Reembolso\CupoSaludService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SocioCartolaController extends Controller
{
    public function index(
        Request $request,
        CupoSaludService $cupo,
        SaludCupoProyeccionService $cupoM04,
        CartolaSaludConsultaService $cartola,
    ): JsonResponse {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $anio = (int) $request->integer('anio', now()->year);

        $resumen = $cupoM04->resumenCupo($socio, $anio);
        $pagos = $cartola->pagosSalud($socio, $anio, 1, 100);

        $movimientos = collect($pagos['data'])->map(function (array $p) use ($cupoM04) {
            $cupo = $cupoM04->cupoMovimientoPorPago((int) $p['pago_id']);
            $saldo = $cupoM04->saldoHistorico($cupo);

            return [
                'movimiento_id' => $p['movimiento_id'],
                'fecha' => $p['fecha_efectiva'],
                'tipo' => $p['concepto'],
                'medio' => $p['medio'] ?? '—',
                'referencia' => $p['referencia'],
                'monto' => $p['importe_clp'],
                'saldo' => $saldo['saldo_resultante_clp'],
                'saldo_historico_etiqueta' => $saldo['saldo_historico_etiqueta'],
                'folio' => $p['folio'],
                'recepcion' => $p['recepcion']['estado_etiqueta'],
                'estado_pago' => $p['estado_pago'] ?? 'VIGENTE',
            ];
        })->values()->all();

        return response()->json([
            'anio' => $anio,
            'anual' => $resumen['tope_clp'],
            'utilizado' => $resumen['consumo_neto_clp'],
            'disponible' => $resumen['disponible_clp'],
            'reservado' => $resumen['reservado_clp'],
            'movimientos' => $movimientos,
        ]);
    }

    public function resumen(Request $request, CartolaSaludConsultaService $cartola): JsonResponse
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $anio = (int) $request->integer('anio', now()->year);

        return response()->json(['data' => $cartola->resumen($socio, $anio)]);
    }

    public function movimientos(Request $request, CartolaSaludConsultaService $cartola): JsonResponse
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $anio = (int) $request->integer('anio', now()->year);
        $seccion = $request->string('seccion', 'salud')->toString();
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));

        if ($seccion === 'ayudas') {
            return response()->json($cartola->ayudasBeneficio($socio, $anio, $page, $perPage));
        }
        if ($seccion !== 'salud') {
            return response()->json(['data' => [], 'meta' => ['total' => 0]]);
        }

        return response()->json($cartola->pagosSalud($socio, $anio, $page, $perPage));
    }

    public function movimientoDetalle(
        Request $request,
        string $movimientoId,
        CartolaSaludConsultaService $cartola,
    ): JsonResponse {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

        $detalle = $cartola->detalleSalud($socio, $movimientoId);
        if ($detalle === null) {
            $detalle = $cartola->detalleAyuda($socio, $movimientoId);
        }
        abort_if($detalle === null, 404);

        return response()->json(['data' => $detalle]);
    }

    public function recepcion(
        Request $request,
        string $movimientoId,
        CartolaSaludConsultaService $cartola,
        SaludPagoProyeccionService $pagoM09,
    ): JsonResponse {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

        $pago = $cartola->pagoPropio($socio, $movimientoId);
        abort_if($pago === null, 404);

        return response()->json(['data' => $pagoM09->recepcion($pago)]);
    }

    public function aportes(Request $request, AporteIndividualCartolaProyeccionService $aportes): JsonResponse
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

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
        string $movimientoId,
        EntregarColillaPagoSaludService $colilla,
    ) {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

        return $colilla->descargar($socio, $request->user(), $movimientoId);
    }
}