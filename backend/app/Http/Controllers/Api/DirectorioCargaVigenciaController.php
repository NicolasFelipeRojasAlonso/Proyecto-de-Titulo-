<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M03\M03DirectorioCargaRectificacionRunService;
use App\Services\M03\M03DirectorioCargaVigenciaService;
use Illuminate\Http\Request;

class DirectorioCargaVigenciaController extends Controller
{
    public function consultar(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service)
    {
        $fecha = $request->query('fecha');
        if (! is_string($fecha) || $fecha === '') {
            return response()->json(['message' => 'Parámetro fecha obligatorio.'], 422);
        }
        try {
            return response()->json($service->consultarVigencia($request->user(), $socioId, $cargaId, $fecha));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }
    }

    public function historial(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service)
    {
        return response()->json($service->historialAutorizado($request->user(), $socioId, $cargaId));
    }

    public function baja(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service)
    {
        return $this->mutacion($request, $socioId, $cargaId, $service, 'baja');
    }

    public function reactivacion(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service)
    {
        return $this->mutacion($request, $socioId, $cargaId, $service, 'reactivacion');
    }

    public function rectificarRun(
        Request $request,
        int $socioId,
        int $cargaId,
        M03DirectorioCargaRectificacionRunService $service,
    ) {
        $data = $request->validate([
            'revision_carga_esperada' => ['required', 'integer', 'min:1'],
            'run_nuevo' => ['required', 'string', 'max:20'],
            'confirmacion_misma_persona' => ['required', 'boolean'],
            'causal' => ['required', 'string', 'min:8', 'max:255'],
            'evidencia_privada' => ['required', 'array'],
            'evidencia_privada.referencia' => ['required', 'string', 'min:3', 'max:120'],
            'acto_ref' => ['nullable', 'string', 'max:128'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->rectificar($request->user(), $socioId, $cargaId, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function rechazar(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service)
    {
        $data = $request->validate([
            'revision_carga_esperada' => ['required', 'integer', 'min:1'],
            'causal' => ['required', 'string', 'min:8', 'max:255'],
            'resolucion_pendiente_id' => ['nullable', 'integer', 'min:1'],
        ]);
        try {
            return response()->json($service->registrarRechazoPropuesta(
                $request->user(),
                $socioId,
                $cargaId,
                (int) $data['revision_carga_esperada'],
                $data['causal'],
                isset($data['resolucion_pendiente_id']) ? (int) $data['resolucion_pendiente_id'] : null,
            ));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }
    }

    private function mutacion(Request $request, int $socioId, int $cargaId, M03DirectorioCargaVigenciaService $service, string $tipo)
    {
        $data = $request->validate([
            'revision_carga_esperada' => ['required', 'integer', 'min:1'],
            'fecha_efectiva' => ['required', 'date'],
            'causal' => ['required', 'string', 'min:8', 'max:255'],
            'evidencia_privada' => ['required', 'array'],
            'evidencia_privada.referencia' => ['required', 'string', 'min:3', 'max:120'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $tipo === 'baja'
                ? $service->registrarBaja($request->user(), $socioId, $cargaId, $data, trim($clave))
                : $service->registrarReactivacion($request->user(), $socioId, $cargaId, $data, trim($clave));
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }
}