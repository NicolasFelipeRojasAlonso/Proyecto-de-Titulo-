<?php

namespace App\Services\M02;

use App\Enums\EstadoIncorporacion;
use App\Enums\RolUsuario;
use App\Models\Socio;
use App\Models\User;
use App\Support\RunChileno;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M02BackfillSociosLegadoService
{
    public function __construct(
        private readonly M02SocioAfiliacionIntervaloService $intervalos,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function ejecutar(int $pasada = 1, ?string $claveLote = null): array
    {
        if (! Config::get('bienestar.m02.pv09_backfill_socios_sintetico', true)) {
            throw new HttpException(503, 'Backfill M02 SOC-09 sintético no habilitado.');
        }

        $lote = $claveLote ?? 'M02-LEGADO-DEFAULT';
        $staging = DB::table('m02_socios_legado_staging')->where('clave_lote', $lote)->orderBy('socio_id_preservar')->get();
        if ($staging->isEmpty()) {
            throw new HttpException(422, 'Sin filas de staging para el lote.');
        }

        $this->detectarColisionesRun($lote, $staging);

        $conteos = [
            'socios_materializados' => 0,
            'cargas' => 0,
            'intervalos_certificados' => 0,
            'intervalos_omitidos' => 0,
            'revisiones_run' => (int) DB::table('m02_run_colision_socio_revision')->where('clave_lote', $lote)->count(),
        ];

        unset($conteos['revisiones_run']);

        $revisionBloqueados = DB::table('m02_run_colision_socio_revision')
            ->where('estado', 'REVISION_PENDIENTE')
            ->pluck('staging_socio_id')
            ->unique()
            ->all();

        return DB::transaction(function () use ($staging, $lote, $pasada, $revisionBloqueados) {
            $conteos = [
                'socios_materializados' => 0,
                'cargas' => 0,
                'intervalos_certificados' => 0,
                'intervalos_omitidos' => 0,
                'revisiones_run' => (int) DB::table('m02_run_colision_socio_revision')->count(),
            ];

            foreach ($staging as $fila) {
                if (in_array((int) $fila->id, $revisionBloqueados, true)) {
                    continue;
                }

                $user = User::query()->updateOrCreate(
                    ['email' => $fila->email],
                    [
                        'name' => $fila->nombre,
                        'password' => Hash::make('legado-m02-synth'),
                        'rol' => RolUsuario::Socio,
                    ],
                );

                $existe = Socio::query()->find($fila->socio_id_preservar);
                $payload = [
                    'user_id' => $user->id,
                    'run' => $fila->run,
                    'grado' => $fila->grado,
                    'calidad_contractual' => $fila->calidad_contractual,
                    'fecha_ingreso' => $fila->fecha_ingreso,
                    'fecha_cese' => $fila->fecha_cese,
                    'fecha_habilitacion_beneficios' => $fila->fecha_habilitacion,
                    'cobertura_historica' => $fila->tiene_evidencia_intervalo ? 'certificada' : 'incompleta',
                    'folio_incorporacion_ref' => $fila->folio_incorporacion,
                ];
                if ($existe === null) {
                    DB::table('socios')->insert(array_merge(['id' => $fila->socio_id_preservar], $payload, [
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                } else {
                    Socio::query()->whereKey($fila->socio_id_preservar)->update($payload);
                }

                $socio = Socio::query()->findOrFail($fila->socio_id_preservar);

                DB::table('solicitudes_incorporacion')->updateOrInsert(
                    ['folio' => $fila->folio_incorporacion],
                    [
                        'user_id' => $user->id,
                        'run' => $fila->run,
                        'nombre' => $fila->nombre,
                        'grado' => $fila->grado,
                        'calidad_contractual' => $fila->calidad_contractual,
                        'estado' => EstadoIncorporacion::Aprobada->value,
                        'acepta_descuento_4' => true,
                        'resuelto_at' => $fila->fecha_ingreso,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );

                $cargasStaging = DB::table('m02_socios_legado_cargas_staging')
                    ->where('staging_socio_id', $fila->id)
                    ->get();
                foreach ($cargasStaging as $carga) {
                    DB::table('cargas_familiares')->updateOrInsert(
                        [
                            'socio_id' => $socio->id,
                            'run' => $carga->run,
                        ],
                        [
                            'nombre' => $carga->nombre,
                            'estado' => 'activa',
                            'revision_identidad' => 1,
                            'run_normalizado' => RunChileno::normalizar((string) $carga->run),
                            'cobertura_historica' => $fila->tiene_evidencia_intervalo ? 'certificada' : 'incompleta',
                            'es_canonica' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                    );
                    $conteos['cargas']++;
                }

                if ($fila->tiene_evidencia_intervalo) {
                    $evidencia = DB::table('m02_socios_legado_evidencia')
                        ->where('socio_id', $socio->id)
                        ->first();
                    if ($evidencia === null) {
                        DB::table('m02_socios_legado_evidencia')->insert([
                            'socio_id' => $socio->id,
                            'desde' => $fila->fecha_ingreso,
                            'hasta_exclusivo' => $fila->fecha_cese,
                            'fuente_ref' => 'M02_LEGADO_SYNTH',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $yaIntervalo = DB::table('socio_afiliacion_vigencias')
                        ->where('socio_id', $socio->id)
                        ->where('desde', $fila->fecha_ingreso)
                        ->exists();
                    if (! $yaIntervalo) {
                        $this->intervalos->registrarIntervalo(
                            $socio,
                            $fila->fecha_ingreso,
                            $fila->fecha_cese,
                            'M02_BACKFILL_LEGADO',
                            1,
                            'LEGADO-SYNTH',
                        );
                    }
                    $conteos['intervalos_certificados']++;

                    DB::table('m02_vigencias_certificadas')->updateOrInsert(
                        ['socio_id' => $socio->id],
                        [
                            'certificado_historico' => true,
                            'documento_evidencia_id' => null,
                            'updated_at' => now(),
                            'created_at' => now(),
                        ],
                    );
                } else {
                    $conteos['intervalos_omitidos']++;
                    DB::table('m02_vigencias_certificadas')->updateOrInsert(
                        ['socio_id' => $socio->id],
                        [
                            'certificado_historico' => false,
                            'documento_evidencia_id' => null,
                            'updated_at' => now(),
                            'created_at' => now(),
                        ],
                    );
                }

                DB::table('m02_socios_legado_staging')->where('id', $fila->id)->update(['procesado' => true]);
                $conteos['socios_materializados']++;
            }

            DB::table('m02_backfill_socios_ledger')->updateOrInsert(
                ['clave_lote' => $lote, 'pasada' => $pasada],
                [
                    'conteos' => json_encode($conteos, JSON_THROW_ON_ERROR),
                    'motor' => DB::connection()->getDriverName(),
                    'ejecutado_at' => now(),
                ],
            );

            return ['lote' => $lote, 'pasada' => $pasada, 'conteos' => $conteos];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function huellaEstado(): array
    {
        return [
            'socios' => DB::table('socios')->orderBy('id')->get(['id', 'run', 'fecha_ingreso', 'fecha_habilitacion_beneficios', 'folio_incorporacion_ref', 'cobertura_historica'])->map(fn ($r) => (array) $r)->all(),
            'cargas' => DB::table('cargas_familiares')->orderBy('id')->count(),
            'folios' => DB::table('solicitudes_incorporacion')->orderBy('folio')->pluck('folio', 'id')->all(),
            'intervalos' => DB::table('socio_afiliacion_vigencias')->orderBy('id')->count(),
            'certificados' => DB::table('m02_vigencias_certificadas')->orderBy('socio_id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $staging
     */
    private function detectarColisionesRun(string $lote, \Illuminate\Support\Collection $staging): void
    {
        $porRun = [];
        foreach ($staging as $fila) {
            $norm = RunChileno::normalizar((string) $fila->run);
            if ($norm === '') {
                continue;
            }
            $porRun[$norm][] = $fila;
        }

        foreach ($porRun as $norm => $filas) {
            if (count($filas) < 2) {
                continue;
            }
            usort($filas, fn ($x, $y) => (int) $x->socio_id_preservar <=> (int) $y->socio_id_preservar);
            $canonica = $filas[0];
            for ($i = 1; $i < count($filas); $i++) {
                $sombra = $filas[$i];
                DB::table('m02_run_colision_socio_revision')->updateOrInsert(
                    [
                        'run_normalizado' => $norm,
                        'staging_socio_id' => $sombra->id,
                        'staging_conflicto_id' => $canonica->id,
                    ],
                    [
                        'estado' => 'REVISION_PENDIENTE',
                        'motivo' => 'RUN repetido entre fichas históricas; revisión RR.HH. requerida.',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ],
                );
            }
        }

        unset($lote);
    }
}