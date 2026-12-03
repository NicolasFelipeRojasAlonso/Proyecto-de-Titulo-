<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M06\M06ImportacionBonosService;
use App\Services\M06\M06LiquidacionAvanceService;
use App\Services\M06\M06LiquidacionBonosService;
use App\Services\M06\M06ExportacionNominaService;
use App\Services\M06\M06LiquidacionDespachoService;
use App\Services\M06\M06LiquidacionPartidaCierreSinPagoService;
use App\Services\M05\M06VacacionesDecretoConsultaService;
use Illuminate\Http\Request;

class DirectorioBonosMasivosController extends Controller
{
    public function indexLiquidaciones(Request $request, M06LiquidacionBonosService $service)
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);

        return response()->json($service->listar($request->user(), $page, $perPage));
    }

    public function showLiquidacion(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        return response()->json($service->detalle($request->user(), $id));
    }

    public function storeLiquidacion(Request $request, M06LiquidacionBonosService $service)
    {
        $data = $request->validate([
            'beneficio_codigo' => ['required', 'string', 'max:64'],
            'periodo_clave' => ['required', 'string', 'max:16'],
            'fecha_corte' => ['required', 'date'],
            'fecha_referencia_regla' => ['required', 'date'],
            'respaldo_documento_id' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json($service->crear($request->user(), $data)['body'], 201);
    }

    public function cargarFuentes(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        try {
            $res = $service->cargarPadron($request->user(), $id);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function importarLiquidacion(Request $request, int $id, M06ImportacionBonosService $importacion)
    {
        $data = $request->validate([
            'perfil_codigo' => ['required', 'string', 'max:64'],
            'perfil_version' => ['required', 'integer', 'min:1'],
            'archivo' => ['required', 'file', 'max:5120'],
        ]);
        try {
            $res = $importacion->importar(
                $request->user(),
                $id,
                trim($data['perfil_codigo']),
                (int) $data['perfil_version'],
                $request->file('archivo'),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function historialImportaciones(Request $request, int $id, M06ImportacionBonosService $importacion)
    {
        $res = $importacion->historial($request->user(), $id);

        return response()->json($res['body'], $res['status']);
    }

    public function calcular(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        try {
            $res = $service->calcular($request->user(), $id);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function validar(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        $data = $request->validate([
            'revision_id' => ['required', 'integer', 'min:1'],
            'version_esperada' => ['required', 'integer', 'min:1'],
        ]);
        try {
            $res = $service->validar(
                $request->user(),
                $id,
                (int) $data['revision_id'],
                (int) $data['version_esperada'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function partidas(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        $revisionId = (int) $request->query('revision_id', 0);
        if ($revisionId < 1) {
            return response()->json(['message' => 'revision_id es obligatorio.'], 422);
        }
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 50);

        return response()->json($service->listarPartidas($request->user(), $id, $revisionId, $page, $perPage));
    }

    public function confirmar(Request $request, int $id, M06LiquidacionBonosService $service)
    {
        $data = $request->validate([
            'revision_id' => ['required', 'integer', 'min:1'],
            'version_esperada' => ['required', 'integer', 'min:1'],
            'huella' => ['required', 'string', 'size:64'],
            'evidencia_acuerdo_id' => ['required', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->confirmar(
                $request->user(),
                $id,
                (int) $data['revision_id'],
                (int) $data['version_esperada'],
                trim($data['huella']),
                (int) $data['evidencia_acuerdo_id'],
                trim($clave),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function avance(Request $request, int $id, M06LiquidacionAvanceService $avance)
    {
        return response()->json($avance->avance($request->user(), $id));
    }

    public function procesar(Request $request, int $id, M06LiquidacionDespachoService $despacho)
    {
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $despacho->procesar($request->user(), $id, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function cerrarPartidaSinPago(
        Request $request,
        int $id,
        int $partidaId,
        M06LiquidacionPartidaCierreSinPagoService $cierre,
    ) {
        $data = $request->validate([
            'version_liquidacion_esperada' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $cierre->cerrar(
                $request->user(),
                $id,
                $partidaId,
                (int) $data['version_liquidacion_esperada'],
                $data['motivo'],
                trim($clave),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function exportarNomina(Request $request, int $id, M06ExportacionNominaService $exportacion)
    {
        $revisionId = (int) $request->query('revision_id', 0);
        if ($revisionId < 1) {
            return response()->json(['message' => 'revision_id es obligatorio.'], 422);
        }
        $res = $exportacion->exportar($request->user(), $id, $revisionId);

        return response($res['binario'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$res['nombre_archivo'].'"',
            'X-M06-Nomina-Rotulo' => $res['rotulo'],
        ]);
    }

    public function metadatosDecretoVacaciones(Request $request, int $documentoId, M06VacacionesDecretoConsultaService $consulta)
    {
        return response()->json($consulta->metadatos($request->user(), $documentoId));
    }
}