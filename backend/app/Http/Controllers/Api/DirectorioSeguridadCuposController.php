<?php

namespace App\Http\Controllers\Api;

use App\Enums\AlcanceM11;
use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\ConsultaCuposDirectivosService;
use App\Services\M11\Cupos\CupoOcupacionCicloService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DirectorioSeguridadCuposController extends Controller
{
    private const PERMISO_CONSULTAR = 'seguridad.cupo.consultar';

    public function __construct(
        private readonly ConsultaCuposDirectivosService $consulta,
        private readonly CupoOcupacionCicloService $ciclo,
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        if (! $this->autorizacion->autorizar($actor, self::PERMISO_CONSULTAR, AlcanceM11::Global)) {
            abort(403);
        }

        $payload = $this->consulta->listar($actor);

        return response()->json($payload);
    }

    public function asignar(Request $request, int $numero): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'usuario_id' => ['required', 'integer', 'exists:users,id'],
            'desde_at' => ['required', 'date'],
            'hasta_at' => ['nullable', 'date', 'after:desde_at'],
            'evidencia_id' => ['nullable', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->ciclo->asignar(
                $request->user(),
                $numero,
                (int) $data['version_control'],
                (int) $data['usuario_id'],
                (string) $data['desde_at'],
                $data['hasta_at'] ?? null,
                isset($data['evidencia_id']) ? (int) $data['evidencia_id'] : null,
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function habilitar(Request $request, int $numero): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'ocupacion_id' => ['required', 'integer', 'min:1'],
            'roles_codigos' => ['required', 'array', 'min:1'],
            'roles_codigos.*' => ['required', 'string', 'max:60'],
            'motivo' => ['required', 'string', 'max:500'],
            'evidencia_id' => ['required', 'integer', 'min:1'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->ciclo->habilitar(
                $request->user(),
                $numero,
                (int) $data['version_control'],
                (int) $data['ocupacion_id'],
                $data['roles_codigos'],
                (string) $data['motivo'],
                (int) $data['evidencia_id'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function suspender(Request $request, int $numero): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'ocupacion_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
            'evidencia_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->ciclo->suspender(
                $request->user(),
                $numero,
                (int) $data['version_control'],
                (int) $data['ocupacion_id'],
                (string) $data['motivo'],
                isset($data['evidencia_id']) ? (int) $data['evidencia_id'] : null,
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function revocar(Request $request, int $numero): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'ocupacion_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
            'evidencia_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->ciclo->revocar(
                $request->user(),
                $numero,
                (int) $data['version_control'],
                (int) $data['ocupacion_id'],
                (string) $data['motivo'],
                isset($data['evidencia_id']) ? (int) $data['evidencia_id'] : null,
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }
}