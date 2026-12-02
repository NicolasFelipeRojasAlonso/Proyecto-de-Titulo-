<?php

namespace App\Services\M10;

use App\Enums\AlcanceM11;
use App\Models\Socio;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Support\Facades\DB;

final class CartolaAccesoM11
{
    public const PERMISO_CARTOLA = 'cartola.cartola.consultar';

    public const PERMISO_MOVIMIENTO = 'cartola.movimiento.consultar';

    public const PERMISO_RECEPCION = 'cartola.recepcion.consultar';

    public const PERMISO_COLILLA = 'cartola.colilla.descargar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly ResolverCapacidadesEfectivas $capacidades,
    ) {}

    public function socioConsultable(User $actor, Socio $socio): bool
    {
        $contexto = [
            'socio_user_id' => (int) $socio->user_id,
            'titular_user_id' => (int) $actor->id,
        ];

        if ($this->autorizarConAlcances($actor, self::PERMISO_CARTOLA, $contexto, [AlcanceM11::Global, AlcanceM11::Comite])) {
            return true;
        }

        if ($this->autorizarConAlcances($actor, self::PERMISO_CARTOLA, $contexto, [AlcanceM11::Asignado])) {
            return $this->asignacionVigente($actor, $socio);
        }

        return false;
    }

    public function asignacionVigente(User $actor, Socio $socio): bool
    {
        return DB::table('m10_cartola_asignaciones')
            ->where('directivo_user_id', $actor->id)
            ->where('socio_id', $socio->id)
            ->exists();
    }

    public function movimientoConsultable(User $actor, Socio $socio): bool
    {
        if (! $this->socioConsultable($actor, $socio)) {
            return false;
        }

        $contexto = [
            'socio_user_id' => (int) $socio->user_id,
            'titular_user_id' => (int) $actor->id,
        ];

        return $this->autorizarConAlcances($actor, self::PERMISO_MOVIMIENTO, $contexto);
    }

    public function recepcionConsultable(User $actor, Socio $socio): bool
    {
        if (! $this->movimientoConsultable($actor, $socio)) {
            return false;
        }

        $contexto = [
            'socio_user_id' => (int) $socio->user_id,
            'titular_user_id' => (int) $actor->id,
        ];

        return $this->autorizarConAlcances($actor, self::PERMISO_RECEPCION, $contexto)
            || $this->autorizarConAlcances($actor, 'reembolsos.solicitud.consultar', $contexto);
    }

    public function colillaDescargable(User $actor, Socio $socio): bool
    {
        if (! $this->movimientoConsultable($actor, $socio)) {
            return false;
        }

        $contexto = [
            'socio_user_id' => (int) $socio->user_id,
            'titular_user_id' => (int) $actor->id,
        ];

        return $this->autorizarConAlcances($actor, self::PERMISO_COLILLA, $contexto)
            || $this->autorizarConAlcances($actor, 'reembolsos.documento.descargar', $contexto);
    }

    public function tienePermisoCartolaSinAlcance(User $actor, Socio $socio): bool
    {
        $resumen = $this->capacidades->resolver($actor);

        return $resumen->mejorAlcance(self::PERMISO_CARTOLA) !== null
            && ! $this->socioConsultable($actor, $socio);
    }

    /**
     * @param  array{socio_user_id: int, titular_user_id?: int}  $contexto
     */
    /**
     * @param  list<AlcanceM11>  $alcances
     * @param  array{socio_user_id: int, titular_user_id?: int}  $contexto
     */
    private function autorizarConAlcances(User $actor, string $codigo, array $contexto, ?array $alcances = null): bool
    {
        $alcances ??= [AlcanceM11::Global, AlcanceM11::Comite, AlcanceM11::Asignado];

        foreach ($alcances as $alcance) {
            if ($this->autorizacion->autorizar($actor, $codigo, $alcance, $contexto)) {
                return true;
            }
        }

        return false;
    }
}