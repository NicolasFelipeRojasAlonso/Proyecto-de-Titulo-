<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M05\M05DirectorioBeneficiosService;
use App\Services\M05\M05DirectorioVacacionesActoService;
use Illuminate\Http\Request;

class DirectorioBeneficiosController extends Controller
{
    public function indexSolicitudes(Request $request, M05DirectorioBeneficiosService $service)
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);
        $estado = $request->query('estado');

        return response()->json($service->listar($request->user(), $page, $perPage, is_string($estado) ? $estado : null));
    }

    public function showSolicitud(Request $request, int $id, M05DirectorioBeneficiosService $service)
    {
        try {
            $body = $service->detalle($request->user(), $id);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($body);
    }

    public function tomar(Request $request, int $id, M05DirectorioBeneficiosService $service)
    {
        $data = $request->validate([
            'revision_expediente_esperada' => ['required', 'integer', 'min:1'],
        ]);
        try {
            $res = $service->tomar($request->user(), $id, (int) $data['revision_expediente_esperada']);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function resolver(Request $request, int $id, M05DirectorioBeneficiosService $service)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:observar,rechazar,aprobar'],
            'revision_expediente_esperada' => ['required', 'integer', 'min:1'],
            'causal' => ['required', 'string', 'min:8'],
            'mensaje_socio' => ['required', 'string', 'min:8'],
            'nota_interna' => ['nullable', 'string'],
            'evidencia_id' => ['nullable', 'integer'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->resolver($request->user(), $id, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function descargarDocumento(Request $request, int $id, int $documento, M05DirectorioBeneficiosService $service)
    {
        return $service->descargarDocumento($request->user(), $id, $documento);
    }

    public function confirmarVacacionesActo(Request $request, M05DirectorioVacacionesActoService $vacaciones)
    {
        $data = $request->validate([
            'socio_id' => ['required', 'integer', 'min:1'],
            'periodo_clave' => ['required', 'string', 'max:16'],
            'decreto_ref' => ['required', 'string', 'max:64'],
            'respaldo_documento_id' => ['required', 'integer', 'min:1'],
            'fecha_referencia_regla' => ['required', 'date'],
            'evidencia_acta_id' => ['required', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $vacaciones->confirmar($request->user(), $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }
}