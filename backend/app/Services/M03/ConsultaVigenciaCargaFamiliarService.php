<?php

namespace App\Services\M03;

use App\Models\CargaFamiliar;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vigencia histórica M03 a una fecha de consulta (no infiere solo desde ficha vigente).
 */
final class ConsultaVigenciaCargaFamiliarService
{
    /**
     * @return array{
     *   acreditada: bool,
     *   codigo: string,
     *   mensaje: string,
     *   fecha_consulta: string,
     *   vigencia_desde: ?string,
     *   vigencia_hasta_exclusivo: ?string,
     *   fuente: string,
     *   identidad_version_id: ?int
     * }
     */
    public function vigenciaEnFecha(CargaFamiliar $carga, string $fechaConsulta): array
    {
        $fecha = Carbon::parse($fechaConsulta)->startOfDay()->toDateString();
        $filas = DB::table('carga_familiar_vigencias')
            ->where('carga_id', $carga->id)
            ->orderBy('desde')
            ->get();

        if ($filas->isEmpty()) {
            return [
                'acreditada' => false,
                'codigo' => 'SIN_EVIDENCIA_HISTORICA',
                'mensaje' => 'No hay trazabilidad M03 de vigencia para esta carga; no se infiere desde la ficha actual.',
                'fecha_consulta' => $fecha,
                'vigencia_desde' => null,
                'vigencia_hasta_exclusivo' => null,
                'fuente' => 'M03',
                'identidad_version_id' => null,
            ];
        }

        foreach ($filas as $fila) {
            $desde = (string) $fila->desde;
            $hasta = $fila->hasta_exclusivo !== null ? (string) $fila->hasta_exclusivo : null;
            if ($fecha < $desde) {
                continue;
            }
            if ($hasta !== null && $fecha >= $hasta) {
                continue;
            }

            return [
                'acreditada' => true,
                'codigo' => 'VIGENTE_ACREDITADA',
                'mensaje' => 'Vigencia acreditada a la fecha de evaluación.',
                'fecha_consulta' => $fecha,
                'vigencia_desde' => $desde,
                'vigencia_hasta_exclusivo' => $hasta,
                'fuente' => (string) $fila->fuente,
                'identidad_version_id' => $fila->identidad_version_id !== null ? (int) $fila->identidad_version_id : null,
            ];
        }

        return [
            'acreditada' => false,
            'codigo' => 'FUERA_VIGENCIA',
            'mensaje' => 'La carga no estaba vigente a la fecha del evento según historial M03.',
            'fecha_consulta' => $fecha,
            'vigencia_desde' => null,
            'vigencia_hasta_exclusivo' => null,
            'fuente' => 'M03',
            'identidad_version_id' => null,
        ];
    }

    /**
     * @return list<array{desde: string, hasta_exclusivo: ?string, fuente: string, identidad_version_id: ?int}>
     */
    public function intervalos(CargaFamiliar $carga): array
    {
        return DB::table('carga_familiar_vigencias')
            ->where('carga_id', $carga->id)
            ->orderBy('desde')
            ->get()
            ->map(fn ($fila) => [
                'desde' => (string) $fila->desde,
                'hasta_exclusivo' => $fila->hasta_exclusivo !== null ? (string) $fila->hasta_exclusivo : null,
                'fuente' => (string) $fila->fuente,
                'identidad_version_id' => $fila->identidad_version_id !== null ? (int) $fila->identidad_version_id : null,
            ])
            ->all();
    }

    /**
     * Resoluciones autorizadas sin evidencia privada.
     *
     * @return list<array{id: int, tipo: string, estado: string, fecha_efectiva: string, causal: string, revision_carga: int, created_at: string}>
     */
    public function resolucionesAutorizadas(int $cargaId): array
    {
        return DB::table('carga_familiar_resoluciones')
            ->where('carga_id', $cargaId)
            ->orderByDesc('id')
            ->get(['id', 'tipo', 'estado', 'fecha_efectiva', 'causal', 'revision_carga', 'created_at'])
            ->map(fn ($fila) => [
                'id' => (int) $fila->id,
                'tipo' => (string) $fila->tipo,
                'estado' => (string) $fila->estado,
                'fecha_efectiva' => (string) $fila->fecha_efectiva,
                'causal' => (string) $fila->causal,
                'revision_carga' => (int) $fila->revision_carga,
                'created_at' => (string) $fila->created_at,
            ])
            ->all();
    }
}