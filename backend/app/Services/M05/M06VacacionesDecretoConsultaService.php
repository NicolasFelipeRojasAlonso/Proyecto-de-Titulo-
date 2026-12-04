<?php

namespace App\Services\M05;

use App\Enums\AlcanceM11;
use App\Models\Socio;
use App\Models\User;
use App\Services\M06\M06BonosAccesoM11;
use App\Services\M10\CartolaAccesoM11;
use App\Services\M11\AutorizacionCapacidadM11;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * LOT-11: metadatos de decreto sin exponer archivo a operadores fuera de alcance.
 */
final class M06VacacionesDecretoConsultaService
{
    public function __construct(
        private readonly M06BonosAccesoM11 $accesoBonos,
        private readonly VacacionesDecretoEvidenciaService $decretos,
        private readonly CartolaAccesoM11 $cartolaAlcance,
        private readonly AutorizacionCapacidadM11 $m11,
    ) {}

    /**
     * @return array{data: array<string, mixed>}
     */
    public function metadatos(User $actor, int $documentoId): array
    {
        $this->accesoBonos->puedeConsultar($actor);

        $socioId = $this->decretos->socioIdRespaldo($documentoId);
        $socio = Socio::query()->find($socioId);
        if ($socio === null) {
            throw new HttpException(404);
        }

        if (! $this->alcanceDecretoSocio($actor, $socio)) {
            if ($this->cartolaAlcance->tienePermisoCartolaSinAlcance($actor, $socio)) {
                throw new HttpException(404);
            }
            throw new HttpException(403, 'Sin alcance para consultar el decreto de este socio.');
        }

        $ev = $this->decretos->leer($documentoId);

        return [
            'data' => [
                'documento_id' => $documentoId,
                'socio_id' => $ev['socio_id'],
                'periodo_clave' => $ev['periodo_clave'],
                'decreto_ref' => $ev['decreto_ref'],
                'unidad_acreditada' => $ev['unidad_acreditada'],
                'dias_habiles_continuos' => $ev['dias_habiles_continuos'],
            ],
        ];
    }

    private function alcanceDecretoSocio(User $actor, Socio $socio): bool
    {
        if ($this->m11->autorizar($actor, 'bonos.liquidacion.consultar', AlcanceM11::Global)
            || $this->m11->autorizar($actor, 'bonos.liquidacion.consultar', AlcanceM11::Comite)) {
            return true;
        }

        if ($this->m11->autorizar($actor, 'bonos.liquidacion.consultar', AlcanceM11::Asignado)) {
            return $this->cartolaAlcance->socioConsultable($actor, $socio);
        }

        return false;
    }
}