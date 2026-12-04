<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M11\Cupos\PresidenciaTransferenciaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioSeguridadPresidenciaController extends Controller
{
    public function __construct(
        private readonly PresidenciaTransferenciaService $transferencia,
    ) {}

    public function transferir(Request $request): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'usuario_sucesor_id' => ['required', 'integer', 'exists:users,id'],
            'evidencia_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->transferencia->transferir(
                $request->user(),
                (int) $data['version_control'],
                (int) $data['usuario_sucesor_id'],
                (int) $data['evidencia_id'],
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }
}