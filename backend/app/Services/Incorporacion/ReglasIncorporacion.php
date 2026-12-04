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

    public static function zonaPeriodo(): string
    {
        return (string) config('bienestar.incorporacion.zona_horaria_periodo', 'America/Santiago');
    }

    public static function fechaEnZonaPeriodo(?CarbonInterface $fecha = null): CarbonInterface
    {
        if ($fecha === null) {
            return Carbon::now(self::zonaPeriodo());
        }

        return Carbon::instance($fecha)->timezone(self::zonaPeriodo());
    }

    public static function fueraPeriodoOrdinario(?CarbonInterface $fecha = null): bool
    {
        $enZona = self::fechaEnZonaPeriodo($fecha);

        return ! in_array((int) $enZona->month, [1, 2, 3, 4, 5, 6], true);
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