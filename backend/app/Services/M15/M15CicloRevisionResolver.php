<?php

namespace App\Services\M15;

use App\Enums\EstadoIncorporacion;
use App\Enums\EstadoSolicitud;
use App\Models\BeneficioSolicitud;
use App\Models\BeneficioSolicitudHistorial;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\SolicitudIncorporacion;
use Carbon\CarbonInterface;

final class M15CicloRevisionResolver
{
    /** @var list<string> */
    private const INICIO_SALUD = ['creada', 'reenviada', 'corregida'];

    /** @var list<string> */
    private const INICIO_BENEFICIO = ['enviada', 'reenviada', 'corregida'];

    public function inicioCicloSalud(Solicitud $solicitud): ?CarbonInterface
    {
        if ($solicitud->estado === EstadoSolicitud::Observada) {
            return null;
        }
        if (! in_array($solicitud->estado, [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision], true)) {
            return null;
        }

        return $this->desdeHistorial(
            SolicitudHistorial::query()
                ->where('solicitud_id', $solicitud->id)
                ->orderBy('created_at')
                ->get()
                ->all(),
            self::INICIO_SALUD,
            'observada',
        );
    }

    public function inicioCicloBeneficio(BeneficioSolicitud $solicitud): ?CarbonInterface
    {
        if ($solicitud->estado === 'OBSERVADA') {
            return null;
        }
        if (! in_array($solicitud->estado, ['PENDIENTE', 'EN_REVISION'], true)) {
            return null;
        }

        return $this->desdeHistorialBeneficio(
            BeneficioSolicitudHistorial::query()
                ->where('solicitud_id', $solicitud->id)
                ->orderBy('created_at')
                ->get()
                ->all(),
        );
    }

    public function inicioCicloIncorporacion(SolicitudIncorporacion $solicitud): ?CarbonInterface
    {
        if ($solicitud->estado !== EstadoIncorporacion::Pendiente) {
            return null;
        }

        return $solicitud->created_at;
    }

    /**
     * @param  list<\App\Models\SolicitudHistorial>  $filas
     * @param  list<string>  $accionesInicio
     */
    private function desdeHistorial(array $filas, array $accionesInicio, string $accionCierra): ?CarbonInterface
    {
        $inicio = null;
        foreach ($filas as $fila) {
            if ($fila->accion === $accionCierra) {
                $inicio = null;
            }
            if (in_array($fila->accion, $accionesInicio, true)) {
                $inicio = $fila->created_at;
            }
        }

        return $inicio;
    }

    /**
     * @param  list<BeneficioSolicitudHistorial>  $filas
     */
    private function desdeHistorialBeneficio(array $filas): ?CarbonInterface
    {
        $inicio = null;
        foreach ($filas as $fila) {
            if ($fila->accion === 'observada') {
                $inicio = null;
            }
            if (in_array($fila->accion, self::INICIO_BENEFICIO, true)) {
                $inicio = $fila->created_at;
            }
        }

        return $inicio;
    }
}