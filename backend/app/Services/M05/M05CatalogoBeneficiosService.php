<?php

namespace App\Services\M05;

use App\Models\User;
use App\Services\M14\M14ResolucionVersionService;
use Illuminate\Support\Facades\DB;

final class M05CatalogoBeneficiosService
{
    public function __construct(
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly M14ResolucionVersionService $resolucion,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    public function catalogo(User $user, ?string $fechaRef = null): array
    {
        $this->acceso->puedeCatalogo($user);
        $fechaRef ??= $this->resolucion->fechaCivil();

        $reglas = DB::table('reglas_configuracion')->where('clase', 'BENEFICIO')->orderBy('codigo')->get();
        $data = [];
        foreach ($reglas as $regla) {
            $agenda = $this->resolucion->resolverEstadoAgenda((int) $regla->id, $fechaRef);
            $cerrado = ($agenda['tipo_ultimo_hito'] ?? null) === 'CERRAR';
            $vigente = $agenda['estado_efectivo'] === 'VIGENTE' && $agenda['version_id'] !== null;
            if (! $vigente && ! $cerrado) {
                continue;
            }

            $version = $vigente
                ? DB::table('configuracion_versiones')->where('id', $agenda['version_id'])->first()
                : DB::table('configuracion_versiones')
                    ->where('regla_id', (int) $regla->id)
                    ->where('estado', 'PUBLICADA')
                    ->orderByDesc('numero')
                    ->first();
            if (! $version) {
                continue;
            }
            $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
            $data[] = [
                'codigo' => $regla->codigo,
                'regla_id' => (int) $regla->id,
                'etiqueta' => $datos['etiqueta'] ?? $regla->codigo,
                'modalidad' => $datos['modalidad'] ?? null,
                'estado_efectivo' => $vigente ? 'VIGENTE' : 'CERRADO',
                'puede_postular' => $vigente,
                'regla_version_id' => (int) $version->id,
                'regla_version_numero' => (int) $version->numero,
                'fecha_referencia' => $fechaRef,
                'requisitos_documento' => $datos['requisitos_documento'] ?? [],
                'requiere_carga' => (bool) ($datos['requiere_carga'] ?? false),
                'calculo_resumen' => isset($datos['calculo']['tasa_pct']) ? [
                    'metodo' => $datos['calculo']['metodo'] ?? null,
                    'tasa_pct' => $datos['calculo']['tasa_pct'],
                    'base_codigo' => $datos['calculo']['base_codigo'] ?? null,
                ] : null,
            ];
        }

        return ['data' => $data];
    }
}