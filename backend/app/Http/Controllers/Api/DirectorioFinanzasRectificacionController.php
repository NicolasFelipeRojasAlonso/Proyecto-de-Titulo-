<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\FinanzasConflictoException;
use App\Http\Controllers\Controller;
use App\Models\MovimientoFinanciero;
use App\Services\Finanzas\RectificarEgresoReembolsoSaludService;
use Illuminate\Http\Request;

class DirectorioFinanzasRectificacionController extends Controller
{
    public function rectificarReembolsoSalud(
        Request $request,
        int $id,
        RectificarEgresoReembolsoSaludService $service,
    ) {
        $movimiento = MovimientoFinanciero::query()->findOrFail($id);
        $this->authorize('rectificar', $movimiento);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'solicitud_folio' => ['required', 'string', 'max:40'],
            'version_expediente_esperada' => ['required', 'integer', 'min:1'],
            'version_financiera_esperada' => ['required', 'integer', 'min:1'],
            'causal' => ['required', 'string', 'max:40'],
            'motivo' => ['required', 'string', 'max:500'],
            'documento_id' => ['required', 'integer', 'min:1'],
            'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
        ]);

        try {
            $resultado = $service->ejecutar(
                $movimiento,
                $request->user(),
                $data['solicitud_folio'],
                (int) $data['version_expediente_esperada'],
                (int) $data['version_financiera_esperada'],
                $data['causal'],
                $data['motivo'],
                (int) $data['documento_id'],
                $data['fecha_efectiva'],
                trim($clave),
            );
        } catch (FinanzasConflictoException $e) {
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