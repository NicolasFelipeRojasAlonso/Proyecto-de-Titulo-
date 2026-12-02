<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M05\M05BeneficiosSolicitudService;
use App\Services\M05\M05BeneficioVotacionService;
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

    public function votar(Request $request, int $id, M05BeneficioVotacionService $votacion)
    {
        $data = $request->validate([
            'revision_expediente_esperada' => ['required', 'integer', 'min:1'],
            'posicion' => ['required', 'in:favor,contra,FAVOR,CONTRA'],
            'evidencia_acta_id' => ['required', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $votacion->votar(
                $request->user(),
                $id,
                (int) $data['revision_expediente_esperada'],
                (string) $data['posicion'],
                (int) $data['evidencia_acta_id'],
                trim($clave),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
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

    public function storeRegistroAdministrativo(Request $request, M05BeneficiosSolicitudService $solicitudes)
    {
        $data = $request->validate([
            'socio_causante_id' => ['required', 'integer', 'min:1'],
        ]);
        try {
            $res = $solicitudes->crearBorradorAdministrativo($request->user(), (int) $data['socio_causante_id']);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function patchRegistroAdministrativo(Request $request, int $id, M05BeneficiosSolicitudService $solicitudes)
    {
        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'fecha_evento' => ['sometimes', 'date'],
            'fecha_referencia_regla' => ['sometimes', 'nullable', 'date'],
        ]);
        try {
            $res = $solicitudes->actualizarBorradorAdministrativo($request->user(), $id, (int) $data['version_esperada'], $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function storeRegistroAdministrativoDocumento(Request $request, int $id, M05BeneficiosSolicitudService $solicitudes)
    {
        $data = $request->validate([
            'proposito' => ['required', 'string', 'max:64'],
            'archivo' => ['required', 'file'],
        ]);
        try {
            $res = $solicitudes->adjuntarDocumentoAdministrativo($request->user(), $id, $data['proposito'], $data['archivo']);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function enviarRegistroAdministrativo(Request $request, int $id, M05BeneficiosSolicitudService $solicitudes)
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
            $res = $solicitudes->enviarAdministrativo($request->user(), $id, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function patchDestinatarioPago(Request $request, int $id, M05DirectorioBeneficiosService $service)
    {
        $data = $request->validate([
            'verificado' => ['required', 'boolean'],
            'motivo_revision' => ['nullable', 'string', 'max:255'],
            'destinatario_pago_privado' => ['nullable', 'array'],
            'destinatario_pago_privado.nombre' => ['nullable', 'string', 'max:120'],
            'destinatario_pago_privado.run' => ['nullable', 'string', 'max:20'],
            'destinatario_pago_privado.relacion' => ['nullable', 'string', 'max:64'],
        ]);
        try {
            $res = $service->actualizarDestinatarioPago($request->user(), $id, $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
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