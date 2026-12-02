<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M11\Delegaciones\ConsultaDelegacionesSeguridadService;
use App\Services\M11\Delegaciones\DelegacionPermisoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioSeguridadDelegacionesController extends Controller
{
    public function __construct(
        private readonly ConsultaDelegacionesSeguridadService $consulta,
        private readonly DelegacionPermisoService $delegacion,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ocupacion_id' => ['nullable', 'integer', 'min:1'],
            'vigencia' => ['nullable', 'string', 'in:vigente,vencida,revocado,todas'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $payload = $this->consulta->listar(
            $request->user(),
            isset($data['ocupacion_id']) ? (int) $data['ocupacion_id'] : null,
            $data['vigencia'] ?? 'todas',
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 20),
        );

        return response()->json($payload);
    }

    public function elegibles(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ocupacion_destino_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $payload = $this->consulta->elegibles(
                $request->user(),
                (int) $data['ocupacion_destino_id'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($payload);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'ocupacion_destino_id' => ['required', 'integer', 'min:1'],
            'permiso_codigo' => ['required', 'string', 'max:80'],
            'alcance' => ['required', 'string', 'max:24'],
            'desde_at' => ['required', 'date'],
            'hasta_at' => ['required', 'date', 'after:desde_at'],
            'evidencia_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->delegacion->otorgar(
                $request->user(),
                (int) $data['version_control'],
                (int) $data['ocupacion_destino_id'],
                (string) $data['permiso_codigo'],
                (string) $data['alcance'],
                (string) $data['desde_at'],
                (string) $data['hasta_at'],
                (int) $data['evidencia_id'],
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function revocar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->delegacion->revocar(
                $request->user(),
                (int) $data['version_control'],
                $id,
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }
}