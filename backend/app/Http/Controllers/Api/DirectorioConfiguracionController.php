<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M14\M14ConfiguracionReglasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioConfiguracionController extends Controller
{
    public function __construct(
        private readonly M14ConfiguracionReglasService $reglas,
    ) {}

    public function indexReglas(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clase' => ['sometimes', 'string', 'max:24'],
            'fecha_referencia' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->reglas->listarReglas(
            $request->user(),
            $data['clase'] ?? null,
            $data['fecha_referencia'] ?? null,
        ));
    }

    public function showRegla(Request $request, int $regla): JsonResponse
    {
        $data = $request->validate([
            'fecha_referencia' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $this->reglas->detalleRegla(
                $request->user(),
                $regla,
                $data['fecha_referencia'] ?? null,
            ),
        ]);
    }

    public function storeRegla(Request $request): JsonResponse
    {
        $data = $request->validate([
            'codigo' => ['required', 'string', 'max:64'],
            'clase' => ['required', 'string', 'max:24'],
            'esquema_codigo' => ['required', 'string', 'max:64'],
        ]);
        try {
            $resultado = $this->reglas->crearRegla(
                $request->user(),
                $data['codigo'],
                $data['clase'],
                $data['esquema_codigo'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function storeVersion(Request $request, int $regla): JsonResponse
    {
        $data = $request->validate([
            'desde_version_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        try {
            $resultado = $this->reglas->crearVersionBorrador(
                $request->user(),
                $regla,
                isset($data['desde_version_id']) ? (int) $data['desde_version_id'] : null,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function patchVersion(Request $request, int $regla, int $version): JsonResponse
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
            'datos' => ['required', 'array'],
        ]);
        try {
            $resultado = $this->reglas->editarBorrador(
                $request->user(),
                $regla,
                $version,
                (int) $data['revision_esperada'],
                $data['datos'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function descartarVersion(Request $request, int $regla, int $version): JsonResponse
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);
        try {
            $resultado = $this->reglas->descartarBorrador(
                $request->user(),
                $regla,
                $version,
                (int) $data['revision_esperada'],
                $data['motivo'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function simular(Request $request, int $regla, int $version): JsonResponse
    {
        $data = $request->validate([
            'fecha_evaluacion' => ['sometimes', 'date_format:Y-m-d'],
            'entradas' => ['sometimes', 'array'],
        ]);

        return response()->json($this->reglas->simular(
            $request->user(),
            $regla,
            $version,
            $data['fecha_evaluacion'] ?? null,
            $data['entradas'] ?? [],
        ));
    }

    public function publicar(Request $request, int $regla, int $version): JsonResponse
    {
        $data = $request->validate([
            'revision_esperada' => ['required', 'integer', 'min:1'],
            'revision_agenda_esperada' => ['required', 'integer', 'min:0'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fuente_ref' => ['required', 'string', 'max:128'],
            'motivo' => ['required', 'string', 'max:500'],
            'evidencia_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $resultado = $this->reglas->publicar(
                $request->user(),
                $regla,
                $version,
                (int) $data['revision_esperada'],
                (int) $data['revision_agenda_esperada'],
                $data['fecha_desde'],
                $data['fuente_ref'],
                $data['motivo'],
                isset($data['evidencia_id']) ? (int) $data['evidencia_id'] : null,
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function indexProgramaciones(Request $request, int $regla): JsonResponse
    {
        return response()->json(['data' => $this->reglas->listarProgramaciones($request->user(), $regla)]);
    }

    public function storeCierre(Request $request, int $regla): JsonResponse
    {
        $data = $request->validate([
            'revision_agenda_esperada' => ['required', 'integer', 'min:0'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'causal' => ['required', 'string', 'max:500'],
            'evidencia_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $resultado = $this->reglas->programarCierre(
                $request->user(),
                $regla,
                (int) $data['revision_agenda_esperada'],
                $data['fecha_desde'],
                $data['causal'],
                isset($data['evidencia_id']) ? (int) $data['evidencia_id'] : null,
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function cancelarProgramacion(Request $request, int $regla, int $hito): JsonResponse
    {
        $data = $request->validate([
            'revision_agenda_esperada' => ['required', 'integer', 'min:0'],
            'causal' => ['required', 'string', 'max:500'],
        ]);
        try {
            $resultado = $this->reglas->cancelarProgramacion(
                $request->user(),
                $regla,
                $hito,
                (int) $data['revision_agenda_esperada'],
                $data['causal'],
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }
}