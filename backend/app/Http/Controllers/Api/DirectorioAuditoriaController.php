<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M12\ConsultaBitacoraM12Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioAuditoriaController extends Controller
{
    public function index(Request $request, ConsultaBitacoraM12Service $consulta): JsonResponse
    {
        $data = $request->validate([
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d'],
            'modulo' => ['nullable', 'string', 'max:8'],
            'accion' => ['nullable', 'string', 'max:48'],
            'actor_user_id' => ['nullable', 'integer', 'min:1'],
            'cursor' => ['nullable', 'string', 'max:80'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $payload = $consulta->listar(
            $request->user(),
            $data['fecha_desde'] ?? null,
            $data['fecha_hasta'] ?? null,
            $data['modulo'] ?? null,
            $data['accion'] ?? null,
            isset($data['actor_user_id']) ? (int) $data['actor_user_id'] : null,
            $data['cursor'] ?? null,
            (int) ($data['per_page'] ?? 20),
        );

        return response()->json($payload);
    }

    public function show(Request $request, string $id, ConsultaBitacoraM12Service $consulta): JsonResponse
    {
        return response()->json($consulta->detalle($request->user(), $id));
    }
}