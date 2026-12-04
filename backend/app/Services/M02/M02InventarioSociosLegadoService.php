<?php

namespace App\Services\M02;

use App\Support\RunChileno;
use Illuminate\Support\Facades\DB;

/** Inventario previo al backfill SOC-09 (solo lectura). */
final class M02InventarioSociosLegadoService
{
    /**
     * @return array<string, int>
     */
    public function inventariar(?string $claveLote = null): array
    {
        $query = DB::table('m02_socios_legado_staging');
        if ($claveLote !== null && $claveLote !== '') {
            $query->where('clave_lote', $claveLote);
        }
        $filas = $query->get();

        $runs = [];
        foreach ($filas as $fila) {
            $norm = RunChileno::normalizar((string) $fila->run);
            $runs[$norm] = ($runs[$norm] ?? 0) + 1;
        }

        $colisiones = count(array_filter($runs, fn ($c) => $c > 1));

        return [
            'total_staging' => $filas->count(),
            'con_evidencia' => $filas->where('tiene_evidencia_intervalo', true)->count(),
            'sin_evidencia' => $filas->where('tiene_evidencia_intervalo', false)->count(),
            'grupos_run_colision' => $colisiones,
            'revisiones_pendientes' => (int) DB::table('m02_run_colision_socio_revision')->where('estado', 'REVISION_PENDIENTE')->count(),
        ];
    }
}