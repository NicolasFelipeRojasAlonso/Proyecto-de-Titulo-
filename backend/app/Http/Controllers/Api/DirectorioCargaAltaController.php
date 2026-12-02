<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M03\M03DirectorioAltaCargaService;
use Illuminate\Http\Request;

class DirectorioCargaAltaController extends Controller
{
    public function store(Request $request, int $socioId, M03DirectorioAltaCargaService $service)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'run' => ['required', 'string', 'max:20'],
            'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
        ]);
        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }
        try {
            $res = $service->materializar(
                $request->user(),
                $socioId,
                $data['nombre'],
                $data['run'],
                $data['fecha_efectiva'],
                trim($clave),
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }
}