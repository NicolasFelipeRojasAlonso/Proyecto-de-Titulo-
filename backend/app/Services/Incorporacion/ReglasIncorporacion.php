<?php

namespace App\Services\Incorporacion;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class ReglasIncorporacion
{
    /** @return list<string> */
    public static function calidadesValidas(): array
    {
        return ['planta', 'contrata'];
    }

    public static function fueraPeriodoOrdinario(?CarbonInterface $fecha = null): bool
    {
        $fecha ??= Carbon::today();

        return ! in_array((int) $fecha->month, [1, 2, 3, 4, 5, 6], true);
    }

    public static function advertenciaPeriodo(): ?string
    {
        if (config('bienestar.incorporacion.periodo_incorporacion_bloqueante')) {
            if (self::fueraPeriodoOrdinario()) {
                throw new \DomainException('La incorporación solo puede realizarse entre enero y junio.');
            }
        }

        if (self::fueraPeriodoOrdinario()) {
            return (string) config('bienestar.incorporacion.mensaje_periodo_ordinario');
        }

        return null;
    }
}