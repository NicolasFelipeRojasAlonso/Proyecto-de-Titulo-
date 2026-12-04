<?php

namespace App\Services\M15;

use Illuminate\Support\Facades\DB;

final class M15UmbralesAntiguedadService
{
    /**
     * @return list<array{desde: int, hasta: int|null, nivel: string|null, etiqueta: string|null}>
     */
    public function umbralesVigentes(): array
    {
        $codigo = (string) config('bienestar.m15.politica_rf20_codigo', 'ALERTAS_ANTIGUEDAD_RF20_SYNTH');
        if (config('bienestar.m15.usar_m14_si_publicada', true)) {
            $regla = DB::table('reglas_configuracion')->where('codigo', $codigo)->first();
            if ($regla !== null) {
                $version = DB::table('configuracion_versiones')
                    ->where('regla_id', $regla->id)
                    ->where('estado', 'PUBLICADA')
                    ->orderByDesc('numero')
                    ->first();
                if ($version !== null) {
                    $datos = json_decode((string) $version->datos, true);
                    if (is_array($datos['umbrales'] ?? null)) {
                        return $this->normalizar($datos['umbrales']);
                    }
                }
            }
        }

        return $this->normalizar(config('bienestar.m15.umbrales_sinteticos', []));
    }

    public function politicaPublicada(): bool
    {
        return $this->versionPublicadaRf20() !== null
            || (bool) config('bienestar.m15.umbrales_sinteticos_habilitados', true);
    }

    /** Versión M14 publicada RF-20, o null si solo aplica política sintética sin registro. */
    public function versionPublicadaRf20(): ?int
    {
        $codigo = (string) config('bienestar.m15.politica_rf20_codigo', 'ALERTAS_ANTIGUEDAD_RF20_SYNTH');
        $regla = DB::table('reglas_configuracion')->where('codigo', $codigo)->first();
        if ($regla === null) {
            return null;
        }

        $versionId = DB::table('configuracion_versiones')
            ->where('regla_id', $regla->id)
            ->where('estado', 'PUBLICADA')
            ->orderByDesc('numero')
            ->value('id');

        return $versionId !== null ? (int) $versionId : null;
    }

  /**
   * @param  list<array<string, mixed>>  $raw
   * @return list<array{desde: int, hasta: int|null, nivel: string|null, etiqueta: string|null}>
   */
    private function normalizar(array $raw): array
    {
        $out = [];
        foreach ($raw as $row) {
            $out[] = [
                'desde' => (int) ($row['desde'] ?? 0),
                'hasta' => array_key_exists('hasta', $row) && $row['hasta'] !== null ? (int) $row['hasta'] : null,
                'nivel' => isset($row['nivel']) ? ($row['nivel'] !== '' ? (string) $row['nivel'] : null) : null,
                'etiqueta' => isset($row['etiqueta']) ? (string) $row['etiqueta'] : null,
            ];
        }

        return $out;
    }

    public function nivelPorDias(int $dias, bool $politicaActiva): array
    {
        if (! $politicaActiva) {
            return ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];
        }
        foreach ($this->umbralesVigentes() as $u) {
            $hasta = $u['hasta'];
            if ($dias >= $u['desde'] && ($hasta === null || $dias <= $hasta)) {
                $etiqueta = $u['etiqueta'] ?? $this->etiquetaNivel($u['nivel']);

                return [
                    'nivel' => $u['nivel'],
                    'etiqueta' => $etiqueta,
                    'nivel_texto' => $etiqueta ?? 'Sin nivel',
                ];
            }
        }

        return ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];
    }

    private function etiquetaNivel(?string $nivel): ?string
    {
        return match ($nivel) {
            'SEGUIMIENTO' => 'Seguimiento',
            'ATENCION' => 'Atención',
            'REZAGO' => 'Rezago',
            null => null,
            default => $nivel,
        };
    }
}