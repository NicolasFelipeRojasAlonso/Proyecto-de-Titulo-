<?php

namespace App\Services\M10;

use App\Enums\EstadoRecepcionPago;
use App\Models\Pago;
use App\Models\Socio;
use App\Models\SolicitudDocumento;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EntregarColillaPagoSaludService
{
    public function __construct(
        private readonly M10EventoAuditoriaRegistro $auditoria,
    ) {}

    public function descargar(Socio $socio, User $actor, string $cartolaMovimientoId): StreamedResponse
    {
        $pago = Pago::query()
            ->where('cartola_movimiento_id', $cartolaMovimientoId)
            ->whereHas('solicitud', fn ($q) => $q->where('socio_id', $socio->id))
            ->firstOrFail();

        if ($pago->estado_recepcion !== EstadoRecepcionPago::Confirmada->value
            || $pago->colilla_documento_id === null) {
            abort(404);
        }

        $documento = SolicitudDocumento::query()
            ->whereKey($pago->colilla_documento_id)
            ->where('solicitud_id', $pago->solicitud_id)
            ->firstOrFail();

        if ($documento->tipo_requisito !== 'Colilla de pago') {
            abort(404);
        }

        $ruta = $documento->ruta_interna;
        if (! Storage::disk('local')->exists($ruta)) {
            abort(404);
        }

        $this->auditoria->registrarDescargaColilla($actor->id, $cartolaMovimientoId, (int) $pago->id);

        return Storage::disk('local')->download(
            $ruta,
            $documento->nombre_original,
            ['Content-Type' => $documento->mime ?? 'application/octet-stream'],
        );
    }
}