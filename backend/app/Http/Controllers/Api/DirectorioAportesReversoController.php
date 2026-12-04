<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AporteConflictoException;
use App\Http\Controllers\Controller;
use App\Models\AbonoAporte;
use App\Models\RegularizacionAporte;
use App\Services\Aportes\RevertirAbonoAporteService;
use App\Services\Aportes\RevertirRegularizacionAporteService;
use Illuminate\Http\Request;

class DirectorioAportesReversoController extends Controller
{
    public function revertirAbono(Request $request, int $id, RevertirAbonoAporteService $revertir)
    {
        $abono = AbonoAporte::query()->findOrFail($id);
        $this->authorize('revertir', $abono);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
            'documento_id' => ['required', 'integer', 'min:1'],
            'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
        ]);

        try {
            $resultado = $revertir->ejecutar(
                $abono,
                $request->user(),
                (int) $data['version_esperada'],
                $data['motivo'],
                (int) $data['documento_id'],
                $data['fecha_efectiva'],
                trim($clave),
            );
        } catch (AporteConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
            ], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $resultado['data']], $resultado['status']);
    }

    public function revertirRegularizacion(
        Request $request,
        int $id,
        RevertirRegularizacionAporteService $revertir,
    ) {
        $regularizacion = RegularizacionAporte::query()->findOrFail($id);
        $this->authorize('revertir', $regularizacion);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
            'documento_id' => ['required', 'integer', 'min:1'],
            'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
        ]);

        try {
            $resultado = $revertir->ejecutar(
                $regularizacion,
                $request->user(),
                (int) $data['version_esperada'],
                $data['motivo'],
                (int) $data['documento_id'],
                $data['fecha_efectiva'],
                trim($clave),
            );
        } catch (AporteConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
            ], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $resultado['data']], $resultado['status']);
    }
}