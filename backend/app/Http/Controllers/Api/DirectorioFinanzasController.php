<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\Finanzas\FinanzasMovimientoSaludConsultaService;
use App\Services\M09\M09OrdenPagoBeneficioService;
use App\Services\M09\M09OrdenPagoInvalidacionM06Service;
use Illuminate\Http\Request;

class DirectorioFinanzasController extends Controller
{
    public function indexEntregasPendientes(Request $request, M09OrdenPagoBeneficioService $service)
    {
        return response()->json($service->listarEntregasPendientes($request->user()));
    }

    public function recibirEntrega(Request $request, int $entregaId, M09OrdenPagoBeneficioService $service)
    {
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->recibirEntrega($request->user(), $entregaId, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function indexOrdenes(Request $request, M09OrdenPagoBeneficioService $service)
    {
        $estado = $request->query('estado');
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);

        return response()->json($service->listarOrdenes(
            $request->user(),
            $page,
            $perPage,
            is_string($estado) ? $estado : null,
        ));
    }

    public function showOrden(Request $request, int $ordenId, M09OrdenPagoBeneficioService $service)
    {
        try {
            $body = $service->detalleOrden($request->user(), $ordenId);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($body);
    }

    public function pagoTerceroSintetico(Request $request, int $ordenId, M09OrdenPagoBeneficioService $service)
    {
        try {
            return response()->json($service->pagoTerceroSintetico($request->user(), $ordenId));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }
    }

    public function visarOrden(Request $request, int $ordenId, M09OrdenPagoBeneficioService $service)
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->visarOrden($request->user(), $ordenId, (int) $data['revision_esperada'], trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function registrarOrden(Request $request, int $ordenId, M09OrdenPagoBeneficioService $service)
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
            'cuenta_id' => ['required', 'integer', 'min:1'],
            'referencia_pago' => ['required', 'string', 'min:3', 'max:120'],
            'fecha_pago_efectiva' => ['required', 'date'],
            'comprobante_documento_id' => ['required', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->registrarTransferencia($request->user(), $ordenId, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function invalidarOrdenM06(Request $request, int $ordenId, M09OrdenPagoInvalidacionM06Service $service)
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->invalidar($request->user(), $ordenId, (int) $data['revision_esperada'], $data['motivo'], trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function indexMovimientos(Request $request, FinanzasMovimientoSaludConsultaService $consulta)
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);

        return response()->json($consulta->listar($request->user(), $page, $perPage));
    }

    public function showMovimiento(Request $request, int $id, FinanzasMovimientoSaludConsultaService $consulta)
    {
        return response()->json(['data' => $consulta->detalle($request->user(), $id)]);
    }
}