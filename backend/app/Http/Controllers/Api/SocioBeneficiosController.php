<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M05\M05BeneficiosSolicitudService;
use App\Services\M05\M05CatalogoBeneficiosService;
use Illuminate\Http\Request;

class SocioBeneficiosController extends Controller
{
    public function catalogo(Request $request, M05CatalogoBeneficiosService $catalogo)
    {
        $fecha = $request->query('fecha_referencia');
        $body = $catalogo->catalogo($request->user(), is_string($fecha) ? $fecha : null);

        return response()->json($body);
    }

    public function indexSolicitudes(Request $request, M05BeneficiosSolicitudService $service)
    {
        return response()->json($service->listar($request->user()));
    }

    public function storeSolicitud(Request $request, M05BeneficiosSolicitudService $service)
    {
        $data = $request->validate([
            'beneficio_codigo' => ['required', 'string', 'max:64'],
        ]);
        try {
            $res = $service->crearBorrador($request->user(), $data['beneficio_codigo']);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function showSolicitud(Request $request, int $id, M05BeneficiosSolicitudService $service)
    {
        try {
            $body = $service->mostrar($request->user(), $id);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($body);
    }

    public function patchSolicitud(Request $request, int $id, M05BeneficiosSolicitudService $service)
    {
        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'fecha_evento' => ['sometimes', 'date'],
            'carga_id' => ['sometimes', 'nullable', 'integer'],
            'fecha_referencia_regla' => ['sometimes', 'nullable', 'date'],
            'periodo_escolar' => ['sometimes', 'nullable', 'string', 'max:16'],
            'categoria_estudio' => ['sometimes', 'nullable', 'string', 'max:32'],
            'evento_catastrofe' => ['sometimes', 'nullable', 'string', 'max:64'],
            'fuente_informe' => ['sometimes', 'nullable', 'string', 'max:32'],
            'afectacion_acreditada' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);
        try {
            $res = $service->actualizarBorrador($request->user(), $id, (int) $data['version_esperada'], $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function previsualizar(Request $request, int $id, M05BeneficiosSolicitudService $service)
    {
        try {
            $res = $service->previsualizar($request->user(), $id);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function enviar(Request $request, int $id, M05BeneficiosSolicitudService $service)
    {
        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'regla_version_esperada_id' => ['required', 'integer', 'min:1'],
            'base_version_esperada_id' => ['nullable', 'integer', 'min:1'],
            'documento_ids' => ['sometimes', 'array'],
            'documento_ids.*' => ['integer'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->enviar($request->user(), $id, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function storeDocumento(Request $request, int $id, M05BeneficiosSolicitudService $service)
    {
        $data = $request->validate([
            'proposito' => ['required', 'string', 'max:64'],
            'archivo' => ['required', 'file'],
        ]);
        try {
            $res = $service->adjuntarDocumento($request->user(), $id, $data['proposito'], $data['archivo']);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }
}