<?php

namespace App\Services\M08;

use App\Support\M08AporteMunicipalOperativo;

final class M08AporteCalculoMotor
{
    /**
     * @return array{
     *   factor_utm: string,
     *   total_utm: string,
     *   monto_calculado_clp: string
     * }
     */
    public static function calcular(int $cantidadSocios, string $valorUtm): array
    {
        $factor = M08AporteMunicipalOperativo::factorUtm();
        $totalUtm = bcmul(bcmul((string) $cantidadSocios, $factor, 2), '1', 2);
        $monto = bcmul($totalUtm, bcadd($valorUtm, '0', 2), 2);

        return [
            'factor_utm' => $factor,
            'total_utm' => $totalUtm,
            'monto_calculado_clp' => $monto,
        ];
    }
}