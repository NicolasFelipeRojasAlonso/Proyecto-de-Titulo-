<?php

namespace App\Services\M03;

use App\Support\RunChileno;
use Illuminate\Support\Facades\DB;

/** Inventario de solo lectura previo al backfill VIG-10 (M03 p. 14–15 impresas). */
final class M03InventarioLegadoCargasService
{
    /**
     * @return array{
     *   total_cargas: int,
     *   por_socio: int,
     *   run_sin_normalizar: int,
     *   grupos_run_equivalente: int,
     *   duplicados_formato_run: int,
     *   con_evidencia_legado: int,
     *   solo_estado_legado: int,
     *   con_referencia_beneficio: int,
     *   enlaces_declaracion_posibles: int,
     *   ambiguos_previstos: int
     * }
     */
    public function inventariar(): array
    {
        $cargas = DB::table('cargas_familiares')->get(['id', 'socio_id', 'nombre', 'run', 'run_normalizado', 'estado']);
        $total = $cargas->count();
        $porSocio = $cargas->pluck('socio_id')->unique()->count();

        $normPorFila = [];
        $grupos = [];
        foreach ($cargas as $fila) {
            $norm = $fila->run_normalizado ?: RunChileno::normalizar((string) $fila->run);
            $normPorFila[(int) $fila->id] = $norm;
            if ($norm === '') {
                continue;
            }
            $clave = $fila->socio_id.'|'.$norm;
            $grupos[$clave] = ($grupos[$clave] ?? []);
            $grupos[$clave][] = $fila;
        }

        $duplicadosFormato = 0;
        $ambiguos = 0;
        foreach ($grupos as $filas) {
            if (count($filas) < 2) {
                continue;
            }
            $duplicadosFormato++;
            $nombres = array_unique(array_map(fn ($f) => mb_strtolower(trim((string) $f->nombre)), $filas));
            if (count($nombres) > 1) {
                $ambiguos++;
            }
        }

        $conEvidencia = (int) DB::table('m03_legado_evidencia_vigencia')->distinct('carga_id')->count('carga_id');
        $conBeneficio = (int) DB::table('beneficios_solicitudes')->whereNotNull('carga_id')->distinct('carga_id')->count('carga_id');

        $soloEstado = 0;
        foreach ($cargas as $fila) {
            $tieneEvidencia = DB::table('m03_legado_evidencia_vigencia')->where('carga_id', $fila->id)->exists();
            $tieneVigencia = DB::table('carga_familiar_vigencias')->where('carga_id', $fila->id)->exists();
            if (! $tieneEvidencia && ! $tieneVigencia && in_array($fila->estado, ['vigente', 'programada'], true)) {
                $soloEstado++;
            }
        }

        $runSinNorm = $cargas->filter(fn ($f) => $f->run_normalizado === null)->count();

        return [
            'total_cargas' => $total,
            'por_socio' => $porSocio,
            'run_sin_normalizar' => $runSinNorm,
            'grupos_run_equivalente' => count(array_filter($grupos, fn ($g) => count($g) > 1)),
            'duplicados_formato_run' => $duplicadosFormato,
            'con_evidencia_legado' => $conEvidencia,
            'solo_estado_legado' => $soloEstado,
            'con_referencia_beneficio' => $conBeneficio,
            'enlaces_declaracion_posibles' => (int) DB::table('incorporacion_cargas')->count(),
            'ambiguos_previstos' => $ambiguos,
        ];
    }
}