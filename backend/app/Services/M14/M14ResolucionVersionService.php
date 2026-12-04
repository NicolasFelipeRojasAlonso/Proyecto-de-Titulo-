<?php

namespace App\Services\M14;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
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
     * Resuelve el hito aplicable en fecha civil (America/Santiago) sin jobs.
     *
     * @return array{
     *   estado_efectivo: string,
     *   version_id: int|null,
     *   numero: int|null,
     *   fecha_desde: string|null,
     *   programacion_id: int|null,
     *   tipo_ultimo_hito: string|null
     * }
     */
    public function resolverEstadoAgenda(int $reglaId, ?string $fechaRef = null): array
    {
        $fechaRef ??= $this->fechaCivil();

        /** @var Collection<int, object> $todos */
        $todos = DB::table('configuracion_programaciones')
            ->where('regla_id', $reglaId)
            ->whereNull('cancelada_at')
            ->orderBy('fecha_desde')
            ->orderBy('id')
            ->get();

        $aplicables = $todos->filter(fn ($h) => (string) $h->fecha_desde <= $fechaRef);
        $futuros = $todos->filter(fn ($h) => (string) $h->fecha_desde > $fechaRef);

        $ultimo = $aplicables->last();

        if ($ultimo === null) {
            $proxAct = $futuros->first(fn ($h) => $h->tipo === 'ACTIVAR' && $h->version_id !== null);

            if ($proxAct !== null) {
                $version = DB::table('configuracion_versiones')->where('id', $proxAct->version_id)->first();

                return [
                    'estado_efectivo' => 'PROGRAMADA',
                    'version_id' => $version ? (int) $version->id : null,
                    'numero' => $version ? (int) $version->numero : null,
                    'fecha_desde' => (string) $proxAct->fecha_desde,
                    'programacion_id' => (int) $proxAct->id,
                    'tipo_ultimo_hito' => null,
                ];
            }

            return [
                'estado_efectivo' => 'INACTIVA',
                'version_id' => null,
                'numero' => null,
                'fecha_desde' => null,
                'programacion_id' => null,
                'tipo_ultimo_hito' => null,
            ];
        }

        if ($ultimo->tipo === 'CERRAR') {
            $prevAct = $aplicables->filter(fn ($h) => $h->tipo === 'ACTIVAR' && $h->version_id !== null)->last();
            $version = $prevAct
                ? DB::table('configuracion_versiones')->where('id', $prevAct->version_id)->first()
                : null;

            return [
                'estado_efectivo' => 'INACTIVA',
                'version_id' => null,
                'numero' => $version ? (int) $version->numero : null,
                'fecha_desde' => (string) $ultimo->fecha_desde,
                'programacion_id' => (int) $ultimo->id,
                'tipo_ultimo_hito' => 'CERRAR',
            ];
        }

        $version = DB::table('configuracion_versiones')->where('id', $ultimo->version_id)->first();
        if (! $version || $version->estado !== 'PUBLICADA') {
            return [
                'estado_efectivo' => 'INACTIVA',
                'version_id' => null,
                'numero' => null,
                'fecha_desde' => null,
                'programacion_id' => null,
                'tipo_ultimo_hito' => null,
            ];
        }

        return [
            'estado_efectivo' => 'VIGENTE',
            'version_id' => (int) $version->id,
            'numero' => (int) $version->numero,
            'fecha_desde' => (string) $ultimo->fecha_desde,
            'programacion_id' => (int) $ultimo->id,
            'tipo_ultimo_hito' => 'ACTIVAR',
        ];
    }

    /**
     * @return array{version_id: int, numero: int, fecha_desde: string, estado_efectivo: string}|null
     */
    public function versionVigenteProgramada(int $reglaId, ?string $fechaRef = null): ?array
    {
        $res = $this->resolverEstadoAgenda($reglaId, $fechaRef);
        if ($res['estado_efectivo'] !== 'VIGENTE' || $res['version_id'] === null) {
            return null;
        }

        return [
            'version_id' => $res['version_id'],
            'numero' => (int) $res['numero'],
            'fecha_desde' => (string) $res['fecha_desde'],
            'estado_efectivo' => 'VIGENTE',
        ];
    }

    /**
     * @return array{version_id: int, numero: int, fecha_desde: string, estado_efectivo: string}|null
     */
    public function proximaProgramada(int $reglaId, ?string $fechaRef = null): ?array
    {
        $fechaRef ??= $this->fechaCivil();

        $resActual = $this->resolverEstadoAgenda($reglaId, $fechaRef);
        if ($resActual['estado_efectivo'] === 'PROGRAMADA' && $resActual['version_id'] !== null) {
            return [
                'version_id' => $resActual['version_id'],
                'numero' => (int) $resActual['numero'],
                'fecha_desde' => (string) $resActual['fecha_desde'],
                'estado_efectivo' => 'PROGRAMADA',
            ];
        }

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

        if ($resActual['estado_efectivo'] === 'VIGENTE') {
            return [
                'version_id' => (int) $version->id,
                'numero' => (int) $version->numero,
                'fecha_desde' => (string) $futuro->fecha_desde,
                'estado_efectivo' => 'PROGRAMADA',
            ];
        }

        return null;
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