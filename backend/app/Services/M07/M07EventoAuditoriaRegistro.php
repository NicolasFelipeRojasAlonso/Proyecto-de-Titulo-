<?php

namespace App\Services\M07;

use App\Models\AporteEvento;
use App\Models\PeriodoAporte;
use App\Services\M12\M12BitacoraEscritor;

final class M07EventoAuditoriaRegistro
{
    public function __construct(
        private readonly M12BitacoraEscritor $m12,
        private readonly M07BitacoraCambioSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>  $detalle
     */
    public function registrar(
        string $codigo,
        int $actorId,
        ?int $periodoAporteId,
        ?int $importacionDescuentoId,
        array $detalle,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
    ): void {
        if ($periodoAporteId !== null && ! isset($detalle['periodo'])) {
            $periodo = PeriodoAporte::query()->find($periodoAporteId);
            if ($periodo?->periodo) {
                $detalle['periodo'] = $periodo->periodo->format('Y-m');
            }
        }

        $evento = AporteEvento::query()->create([
            'codigo' => $codigo,
            'periodo_aporte_id' => $periodoAporteId,
            'importacion_descuento_id' => $importacionDescuentoId,
            'user_id' => $actorId,
            'detalle' => $detalle,
            'created_at' => now('UTC'),
        ]);

        $cambio = $this->sanitizer->paraBitacora($codigo, $detalle);
        if ($importacionDescuentoId !== null) {
            $cambio['importacion_id'] = $importacionDescuentoId;
        }

        $this->m12->agregarDesdeM07(
            $codigo,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            'aporte_evento:'.$evento->id,
        );
    }
}