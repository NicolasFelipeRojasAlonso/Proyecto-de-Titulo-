<?php

namespace App\Services\M01;

use App\Exceptions\M01LimitadorIndisponibleException;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class M01LimitesAccesoService
{
    public const OP_LOGIN_PAR = 'LOGIN_PAR';

    public const OP_LOGIN_IP = 'LOGIN_IP';

    public const OP_RECUPERACION_IP = 'RECUPERACION_IP';

    public const OP_RECUPERACION_MAIL = 'RECUPERACION_MAIL';

    public const OP_CONFIRMACION_IP = 'CONFIRMACION_IP';

    public function disponible(): bool
    {
        if (config('bienestar.m01.limitador_forzar_indisponible', false)) {
            return false;
        }

        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function exigirDisponible(): void
    {
        if (! $this->disponible()) {
            throw new M01LimitadorIndisponibleException;
        }
    }

    /**
     * @return array{permitido: bool, restantes: int, ventana_segundos: int}
     */
    public function intentar(
        string $operacion,
        string $sujeto,
        int $maximo,
        int $ventanaSegundos,
        ?CarbonInterface $ahora = null,
    ): array {
        $this->exigirDisponible();
        $ahora ??= Carbon::now('UTC');
        $clave = $this->clave($operacion, $sujeto);

        return DB::transaction(function () use ($clave, $maximo, $ventanaSegundos, $ahora) {
            $fila = DB::table('m01_limite_contadores')->where('clave', $clave)->lockForUpdate()->first();
            if ($fila === null) {
                DB::table('m01_limite_contadores')->insert([
                    'clave' => $clave,
                    'ventana_segundos' => $ventanaSegundos,
                    'ventana_inicio' => $ahora->toDateTimeString(),
                    'conteo' => 1,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);

                return [
                    'permitido' => true,
                    'restantes' => max(0, $maximo - 1),
                    'ventana_segundos' => $ventanaSegundos,
                ];
            }

            $inicio = $fila->ventana_inicio !== null
                ? Carbon::parse($fila->ventana_inicio, 'UTC')
                : $ahora;
            $conteo = (int) $fila->conteo;
            if ($ahora->timestamp >= $inicio->timestamp + $ventanaSegundos) {
                $inicio = $ahora;
                $conteo = 0;
            }

            if ($conteo >= $maximo) {
                return [
                    'permitido' => false,
                    'restantes' => 0,
                    'ventana_segundos' => $ventanaSegundos,
                ];
            }

            $conteo++;
            DB::table('m01_limite_contadores')->where('id', $fila->id)->update([
                'ventana_inicio' => $inicio->toDateTimeString(),
                'ventana_segundos' => $ventanaSegundos,
                'conteo' => $conteo,
                'updated_at' => $ahora,
            ]);

            return [
                'permitido' => true,
                'restantes' => max(0, $maximo - $conteo),
                'ventana_segundos' => $ventanaSegundos,
            ];
        });
    }

    /**
     * @return array{bloqueado: bool, restantes: int, ventana_segundos: int}
     */
    public function estado(
        string $operacion,
        string $sujeto,
        int $maximo,
        int $ventanaSegundos,
        ?CarbonInterface $ahora = null,
    ): array {
        $this->exigirDisponible();
        $ahora ??= Carbon::now('UTC');
        $clave = $this->clave($operacion, $sujeto);
        $fila = DB::table('m01_limite_contadores')->where('clave', $clave)->first();
        if ($fila === null) {
            return ['bloqueado' => false, 'restantes' => $maximo, 'ventana_segundos' => $ventanaSegundos];
        }
        $inicio = Carbon::parse($fila->ventana_inicio, 'UTC');
        $conteo = (int) $fila->conteo;
        if ($ahora->timestamp >= $inicio->timestamp + $ventanaSegundos) {
            return ['bloqueado' => false, 'restantes' => $maximo, 'ventana_segundos' => $ventanaSegundos];
        }
        $restantes = max(0, $maximo - $conteo);

        return [
            'bloqueado' => $conteo >= $maximo,
            'restantes' => $restantes,
            'ventana_segundos' => $ventanaSegundos,
        ];
    }

    public function clavePublica(string $operacion, string $sujeto): string
    {
        return $this->clave($operacion, $sujeto);
    }

    private function clave(string $operacion, string $sujeto): string
    {
        return 'm01:'.$operacion.':'.hash('sha256', $sujeto);
    }
}