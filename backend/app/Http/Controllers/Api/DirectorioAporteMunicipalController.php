<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AporteConflictoException;
use App\Exceptions\M11ConflictoException;
use App\Http\Controllers\Controller;
use App\Services\M08\M08CalculoAporteMunicipalService;
use App\Services\M08\M08ConfirmarAporteMunicipalService;
use App\Services\M08\M08ConsultaAporteMunicipalService;
use App\Services\M08\M08GuardarAporteMunicipalService;
use App\Services\M08\M08PadronAporteService;
use App\Services\M08\M08TransferenciaAporteMunicipalService;
use App\Services\Finanzas\ComprobantePrivadoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DirectorioAporteMunicipalController extends Controller
{
    public function indexAportes(Request $request, M08ConsultaAporteMunicipalService $consulta)
    {
        $page = (int) $request->query('page', 1);
        $perPage = (int) $request->query('per_page', 20);
        $res = $consulta->listar($request->user(), $page, $perPage);

        return response()->json($res['body'], $res['status']);
    }

    public function showAporte(Request $request, int $id, M08ConsultaAporteMunicipalService $consulta)
    {
        $res = $consulta->detalle($request->user(), $id);

        return response()->json($res['body'], $res['status']);
    }

    public function historialAporte(Request $request, int $id, M08ConsultaAporteMunicipalService $consulta)
    {
        $res = $consulta->historial($request->user(), $id);

        return response()->json($res['body'], $res['status']);
    }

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

    public function storeAporte(Request $request, M08GuardarAporteMunicipalService $guardar)
    {
        $data = $request->validate([
            'padron_id' => ['required', 'integer', 'min:1'],
            'mes_referencia_utm' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'valor_utm' => ['required'],
        ]);
        try {
            $res = $guardar->guardar($request->user(), $data);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function confirmarAporte(Request $request, int $id, M08ConfirmarAporteMunicipalService $confirmar)
    {
        $data = $request->validate([
            'evidencia_acta_id' => ['required', 'integer', 'min:1'],
            'version' => ['nullable', 'integer', 'min:1'],
        ]);
        $clave = (string) $request->header('Idempotency-Key', '');
        try {
            $res = $confirmar->confirmar($request->user(), $id, $data, $clave);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function storeTransferencia(Request $request, int $id, M08TransferenciaAporteMunicipalService $transferencias)
    {
        $data = $request->validate([
            'cuenta_id' => ['required', 'integer', 'min:1'],
            'medio' => ['required', 'string', 'max:40'],
            'fecha_efectiva' => ['required', 'date'],
            'monto_clp' => ['required', 'integer', 'min:1'],
            'referencia' => ['required', 'string', 'max:120'],
            'documento_id' => ['required', 'integer', 'min:1'],
        ]);
        $clave = (string) $request->header('Idempotency-Key', '');
        try {
            $res = $transferencias->registrar($request->user(), $id, $data, $clave);
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        } catch (AporteConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($res['body'], $res['status']);
    }

    public function descargaRespaldoTransferencia(
        Request $request,
        int $documentoId,
        M08TransferenciaAporteMunicipalService $transferencias,
        ComprobantePrivadoService $comprobantes,
    ) {
        try {
            $transferencias->puedeDescargarRespaldo($request->user(), $documentoId);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }

        $ruta = $comprobantes->rutaComprobante($documentoId);
        if (! Storage::disk('local')->exists($ruta)) {
            return response()->json(['message' => 'Respaldo no encontrado.'], 404);
        }

        return response()->download(
            Storage::disk('local')->path($ruta),
            'respaldo-m08-'.$documentoId.'.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store'],
        );
    }
}