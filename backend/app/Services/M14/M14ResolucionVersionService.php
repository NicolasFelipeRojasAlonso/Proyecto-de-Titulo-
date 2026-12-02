<?php

namespace App\Services\M14;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class M14ResolucionVersionService
{
    public const TZ = 'America/Santiago';

    public function fechaCivil(?CarbonInterface $instanteUtc = null): string
    {
        $utc = $instanteUtc ?? now('UTC');

        return $utc->copy()->timezone(self::TZ)->toDateString();
    }

    /**
     * @return array{version_id: int, numero: int, fecha_desde: string, estado_efectivo: string}|null
     */
    public function versionVigenteProgramada(int $reglaId, ?string $fechaRef = null): ?array
    {
        $fechaRef ??= $this->fechaCivil();

        $hitos = DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->whereNotNull('version_id')
            ->where('fecha_desde', '<=', $fechaRef)
            ->orderByDesc('fecha_desde')
            ->get();

        if ($hitos->isEmpty()) {
            return null;
        }

        $activo = $hitos->first();
        $version = DB::table('configuracion_versiones')->where('id', $activo->version_id)->first();
        if (! $version || $version->estado !== 'PUBLICADA') {
            return null;
        }

        return [
            'version_id' => (int) $version->id,
            'numero' => (int) $version->numero,
            'fecha_desde' => (string) $activo->fecha_desde,
            'estado_efectivo' => 'VIGENTE',
        ];
    }

  /**
   * @return array{version_id: int, numero: int, fecha_desde: string, estado_efectivo: string}|null
   */
    public function proximaProgramada(int $reglaId, ?string $fechaRef = null): ?array
    {
        $fechaRef ??= $this->fechaCivil();
        $futuro = DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->whereNotNull('version_id')
            ->where('fecha_desde', '>', $fechaRef)
            ->orderBy('fecha_desde')
            ->first();
        if ($futuro === null) {
            return null;
        }
        $version = DB::table('configuracion_versiones')->where('id', $futuro->version_id)->first();
        if (! $version) {
            return null;
        }

        return [
            'version_id' => (int) $version->id,
            'numero' => (int) $version->numero,
            'fecha_desde' => (string) $futuro->fecha_desde,
            'estado_efectivo' => 'PROGRAMADA',
        ];
    }

    public function baseVigentePorCodigo(string $codigoBase, ?string $fechaRef = null): ?object
    {
        $regla = DB::table('reglas_configuracion')->where('codigo', $codigoBase)->where('clase', 'BASE')->first();
        if (! $regla) {
            return null;
        }
        $res = $this->versionVigenteProgramada((int) $regla->id, $fechaRef);
        if ($res === null) {
            return null;
        }

        return DB::table('configuracion_versiones')->where('id', $res['version_id'])->first();
    }
}