<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M08\M08CalculoAporteMunicipalService;
use App\Services\M08\M08PadronAporteService;
use Illuminate\Http\Request;

class DirectorioAporteMunicipalController extends Controller
{
    public function showPadronPorAnio(Request $request, int $anio, M08PadronAporteService $padrones)
    {
        $res = $padrones->consultarPorAnio($request->user(), $anio);

        return response()->json($res['body'], $res['status']);
    }

    public function storePadron(Request $request, M08PadronAporteService $padrones)
    {
        $data = $request->validate([
            'anio_presupuestario' => ['required', 'integer', 'min:2000', 'max:2100'],
            'fuente_documento_id' => ['nullable', 'integer', 'min:1'],
            'fuente_ref' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            $res = $padrones->generarBorrador($request->user(), $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function confirmarPadron(Request $request, int $id, M08PadronAporteService $padrones)
    {
        $data = $request->validate([
            'evidencia_acta_id' => ['required', 'integer', 'min:1'],
            'fuente_certificada_demostracion_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $clave = (string) $request->header('Idempotency-Key', '');
        try {
            $res = $padrones->confirmar($request->user(), $id, $data, $clave);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function calcular(Request $request, M08CalculoAporteMunicipalService $calculo)
    {
        $data = $request->validate([
            'padron_id' => ['required', 'integer', 'min:1'],
            'mes_referencia_utm' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'valor_utm' => ['required'],
        ]);
        try {
            $res = $calculo->calcular($request->user(), $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }
}