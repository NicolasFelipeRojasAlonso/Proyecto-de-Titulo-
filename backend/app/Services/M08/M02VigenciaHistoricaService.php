<?php

namespace App\Services\M08;

use App\Models\Socio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class M02VigenciaHistoricaService
{
    /**
     * @return list<array{
     *   socio: Socio,
     *   identificacion_historica: string,
     *   fecha_ingreso_ref: string,
     *   fecha_cese_ref: ?string,
     *   evidencia_certificada: bool
     * }>
     */
    public function sociosIncluidosAlCorte(Carbon $corte): array
    {
        $socios = Socio::query()->with('user')->orderBy('id')->get();
        $certificados = DB::table('m02_vigencias_certificadas')
            ->pluck('certificado_historico', 'socio_id');

        $incluidos = [];
        foreach ($socios as $socio) {
            $ingreso = Carbon::parse($socio->fecha_ingreso->toDateString())->startOfDay();
            if ($ingreso->gt($corte)) {
                continue;
            }
            $cese = $socio->fecha_cese
                ? Carbon::parse($socio->fecha_cese->toDateString())->startOfDay()
                : null;
            if ($cese !== null && $cese->lte($corte)) {
                continue;
            }

            $nombre = $socio->user?->name ?? 'Socio';
            $cert = (bool) ($certificados[$socio->id] ?? false);
            $incluidos[] = [
                'socio' => $socio,
                'identificacion_historica' => trim($nombre.' · '.$socio->run),
                'fecha_ingreso_ref' => $ingreso->toDateString(),
                'fecha_cese_ref' => $cese?->toDateString(),
                'evidencia_certificada' => $cert,
                'historia_insuficiente' => ! $cert,
            ];
        }

        return $incluidos;
    }

    /**
     * @param  list<array{evidencia_certificada: bool}>  $incluidos
     */
    public function evidenciaM02Completa(array $incluidos): bool
    {
        if ($incluidos === []) {
            return false;
        }
        foreach ($incluidos as $fila) {
            if (! $fila['evidencia_certificada']) {
                return false;
            }
        }

        return true;
    }
}