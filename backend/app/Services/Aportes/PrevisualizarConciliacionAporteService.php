<?php

namespace App\Services\Aportes;

use App\Enums\EstadoConciliacionAporte;
use App\Exceptions\AporteConflictoException;
use App\Models\ConciliacionAporte;
use App\Models\PeriodoAporte;
use Illuminate\Support\Facades\DB;

final class PrevisualizarConciliacionAporteService
{
    public function __construct(
        private readonly EvaluadorConciliacionAporteService $evaluador,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function ejecutar(PeriodoAporte $periodo, int $versionEsperada): array
    {
        if ((int) $periodo->version_vigente !== $versionEsperada) {
            throw new AporteConflictoException(
                'VERSION_OBSOLETA',
                'La versión del período cambió. Actualice la información e intente nuevamente.',
            );
        }

        $conciliacion = ConciliacionAporte::query()
            ->where('periodo_aporte_id', $periodo->id)
            ->where('version', $versionEsperada)
            ->first();

        if (! $conciliacion) {
            throw new AporteConflictoException('ESTADO_INVALIDO', 'No hay snapshot vigente para previsualizar.');
        }

        if ($conciliacion->estado !== EstadoConciliacionAporte::Pendiente) {
            throw new AporteConflictoException(
                'ESTADO_INVALIDO',
                'El período ya tiene una conciliación confirmada en la versión vigente.',
            );
        }

        $evidenciaAbono = (int) $conciliacion->total_abono_clp > 0;

        $ctx = new PeriodoAporteContexto(
            $periodo->periodo->format('Y-m'),
            $evidenciaAbono,
        );

        return $this->evaluador->evaluar($conciliacion, $ctx);
    }
}