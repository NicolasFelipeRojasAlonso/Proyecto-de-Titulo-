<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SolicitudResource;
use App\Models\Solicitud;
use App\Services\Reembolso\RegistrarPagoReembolsoSaludService;
use App\Services\Reembolso\SolicitudWorkflowService;
use Illuminate\Http\Request;

class DirectorioSolicitudController extends Controller
{
    public function index()
    {
        $items = Solicitud::query()
            ->with(['documentos', 'historial', 'socio.user'])
            ->latest()
            ->get();

        return SolicitudResource::collection($items);
    }

    public function show(string $folio)
    {
        $solicitud = Solicitud::query()->where('folio', $folio)->with(['documentos', 'historial', 'socio.user', 'pago'])->firstOrFail();
        $this->authorize('view', $solicitud);

        return new SolicitudResource($solicitud);
    }

    public function observar(Request $request, string $folio, SolicitudWorkflowService $workflow)
    {
        $solicitud = Solicitud::query()->where('folio', $folio)->with('socio')->firstOrFail();
        $this->authorize('updateDirectorio', $solicitud);
        $data = $request->validate(['observacion' => ['required', 'string', 'min:8']]);

        try {
            $actualizada = $workflow->observar($solicitud, $request->user(), $data['observacion']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new SolicitudResource($actualizada);
    }

    public function rechazar(Request $request, string $folio, SolicitudWorkflowService $workflow)
    {
        $solicitud = Solicitud::query()->where('folio', $folio)->with('socio')->firstOrFail();
        $this->authorize('updateDirectorio', $solicitud);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:8']]);

        try {
            $actualizada = $workflow->rechazar($solicitud, $request->user(), $data['motivo']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new SolicitudResource($actualizada);
    }

    public function aprobar(Request $request, string $folio, SolicitudWorkflowService $workflow)
    {
        $solicitud = Solicitud::query()->where('folio', $folio)->with('socio')->firstOrFail();
        $this->authorize('updateDirectorio', $solicitud);

        $data = $request->validate([
            'monto_aprobado' => ['sometimes', 'integer', 'min:1'],
        ]);

        try {
            $actualizada = $workflow->aprobar(
                $solicitud,
                $request->user(),
                isset($data['monto_aprobado']) ? (int) $data['monto_aprobado'] : null,
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new SolicitudResource($actualizada);
    }

    public function registrarPago(Request $request, string $folio, RegistrarPagoReembolsoSaludService $pago)
    {
        $solicitud = Solicitud::query()->where('folio', $folio)->with('socio', 'pago')->firstOrFail();
        $this->authorize('updateDirectorio', $solicitud);
        $data = $request->validate([
            'medio' => ['required', 'in:transferencia,cheque'],
            'referencia' => ['required', 'string', 'max:80'],
            'fecha_pago' => ['required', 'date'],
            'monto' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $res = $pago->ejecutar(
                $solicitud,
                $request->user(),
                $data['medio'],
                $data['referencia'],
                $data['fecha_pago'],
                (int) $data['monto'],
                $request->header('Idempotency-Key'),
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($res['body'], $res['status']);
    }
}