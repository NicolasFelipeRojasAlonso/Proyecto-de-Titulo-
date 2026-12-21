<?php

namespace App\Services\M13;

use App\Models\ReporteSocioSolicitud;
use App\Models\Socio;
use App\Services\M07\AporteIndividualCartolaProyeccionService;
use App\Services\M10\CartolaSaludConsultaService;

final class ReporteCartolaSocioRevisionService
{
    public function __construct(
        private readonly CartolaSaludConsultaService $cartolaM10,
        private readonly AporteIndividualCartolaProyeccionService $aportesM07,
    ) {}

    /**
     * @param  list<string>  $secciones
     * @return array{salud: string|null, aportes: string|null, ayudas: string|null}
     */
    public function revisionesActuales(Socio $socio, int $anio, array $secciones): array
    {
        return [
            'salud' => in_array('salud', $secciones, true)
                ? $this->cartolaM10->revisionCartolaSalud($socio, $anio)
                : null,
            'aportes' => in_array('aportes', $secciones, true)
                ? $this->aportesM07->resumenSeccion($socio, $anio)['revision_cartola'] ?? null
                : null,
            'ayudas' => in_array('ayudas', $secciones, true)
                ? $this->cartolaM10->revisionCartolaAyudas($socio, $anio)
                : null,
        ];
    }

    public function datosObsoletos(ReporteSocioSolicitud $solicitud, Socio $socio): bool
    {
        $actuales = $this->revisionesActuales($socio, (int) $solicitud->anio, $solicitud->secciones ?? []);

        if ($solicitud->revision_salud !== null && $actuales['salud'] !== $solicitud->revision_salud) {
            return true;
        }
        if ($solicitud->revision_aportes !== null && $actuales['aportes'] !== $solicitud->revision_aportes) {
            return true;
        }
        if ($solicitud->revision_ayudas !== null && $actuales['ayudas'] !== $solicitud->revision_ayudas) {
            return true;
        }

        return false;
    }
}