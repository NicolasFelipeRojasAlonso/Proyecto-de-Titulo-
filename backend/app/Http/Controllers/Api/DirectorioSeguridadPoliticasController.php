<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M11\Politicas\ConsultaPoliticasAccesoService;
use App\Services\M11\Politicas\PoliticaAccesoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioSeguridadPoliticasController extends Controller
{
    public function __construct(
        private readonly ConsultaPoliticasAccesoService $consulta,
        private readonly PoliticaAccesoService $politica,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->consulta->listar($request->user()));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json($this->consulta->detalle($request->user(), $id));
    }

    public function previsualizar(Request $request, int $id): JsonResponse
    {
        return response()->json($this->consulta->previsualizarPublicacion($request->user(), $id));
    }

    public function store(Request $request): JsonResponse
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
            $resultado = $this->politica->crearBorrador(
                $request->user(),
                (int) $data['version_control'],
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'revision' => ['required', 'integer', 'min:1'],
            'rol_permisos_agregar' => ['sometimes', 'array'],
            'rol_permisos_agregar.*.rol_codigo' => ['required_with:rol_permisos_agregar', 'string', 'max:60'],
            'rol_permisos_agregar.*.permiso_codigo' => ['required_with:rol_permisos_agregar', 'string', 'max:80'],
            'rol_permisos_agregar.*.alcance' => ['required_with:rol_permisos_agregar', 'string', 'max:24'],
            'rol_permisos_quitar' => ['sometimes', 'array'],
            'rol_permisos_quitar.*.rol_codigo' => ['required_with:rol_permisos_quitar', 'string', 'max:60'],
            'rol_permisos_quitar.*.permiso_codigo' => ['required_with:rol_permisos_quitar', 'string', 'max:80'],
        ]);

        try {
            $resultado = $this->politica->actualizarBorrador(
                $request->user(),
                $id,
                (int) $data['version_control'],
                (int) $data['revision'],
                array_filter([
                    'rol_permisos_agregar' => $data['rol_permisos_agregar'] ?? null,
                    'rol_permisos_quitar' => $data['rol_permisos_quitar'] ?? null,
                ]),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function publicar(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:0'],
            'revision' => ['required', 'integer', 'min:1'],
            'evidencia_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        try {
            $resultado = $this->politica->publicar(
                $request->user(),
                $id,
                (int) $data['version_control'],
                (int) $data['revision'],
                (int) $data['evidencia_id'],
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'Fallo simulado de auditoría M11.') {
                throw $e;
            }
            throw $e;
        }

        return response()->json($resultado['body'], $resultado['status']);
    }
}