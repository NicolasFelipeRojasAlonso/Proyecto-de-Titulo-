<?php

namespace App\Services\M05;

use App\Models\BeneficioSolicitud;
use App\Services\M14\M14ResolucionVersionService;
use Illuminate\Support\Facades\DB;

final class M05BeneficioReglaDatosService
{
    public function __construct(
        private readonly M14ResolucionVersionService $resolucion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function datosVigentes(BeneficioSolicitud $solicitud): array
    {
        $fechaRef = $solicitud->fecha_referencia_regla?->toDateString()
            ?? $solicitud->fecha_evento?->toDateString()
            ?? $this->resolucion->fechaCivil();

        $agenda = $this->resolucion->resolverEstadoAgenda((int) $solicitud->regla_id, $fechaRef);
        if ($agenda['estado_efectivo'] !== 'VIGENTE' || $agenda['version_id'] === null) {
            return [];
        }
        $version = DB::table('configuracion_versiones')->where('id', $agenda['version_id'])->first();
        if (! $version) {
            return [];
        }

        return json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
    }
}