<?php

namespace App\Services\M11;

use App\Enums\AlcanceM11;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Fachada para Policies de módulo: reevalúa capacidades en cada petición.
 */
final class AutorizacionCapacidadM11
{
    public function __construct(
        private readonly ResolverCapacidadesEfectivas $resolver,
        private readonly EvaluadorAlcanceObjetoM11 $objeto,
    ) {}

    /**
     * @param  array{socio_user_id?: int|null, titular_user_id?: int|null, existe?: bool}  $contexto
     */
    public function autorizar(
        User $user,
        string $codigoPermiso,
        ?AlcanceM11 $alcanceMinimo = null,
        array $contexto = [],
        ?CarbonInterface $ahoraUtc = null,
    ): bool {
        $resumen = $this->resolver->resolver($user, $ahoraUtc);
        $alcance = $resumen->mejorAlcance($codigoPermiso);
        if ($alcance === null) {
            return false;
        }
        if ($alcanceMinimo !== null && ! $alcance->cubre($alcanceMinimo)) {
            return false;
        }

        $efectivo = new Dto\PermisoEfectivo($codigoPermiso, $alcance, 'policy');

        return $this->objeto->autorizaObjeto($user, $efectivo, $contexto);
    }
}