<?php

namespace App\Services\M03;

use App\Support\RunChileno;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M03BackfillCargasLegadoService
{
    public function __construct(
        private readonly M03InventarioLegadoCargasService $inventario,
    ) {}

    /**
     * @return array{pasada: int, inventario_antes: array<string, int>, conteos: array<string, int>, motor: string, idempotente: bool}
     */
    public function ejecutar(int $pasada = 1, ?string $claveLote = null): array
    {
        if (! (bool) Config::get('bienestar.m03.pv10_backfill_sintetico', false)) {
            throw new HttpException(503, 'PV-M03-10 backfill sintético no habilitado (PV-11/PV-13 productivos pendientes).');
        }

        $claveLote = $claveLote ?? 'm03-backfill-legado';
        $motor = (string) Config::get('database.default', 'sqlite');
        $inventarioAntes = $this->inventario->inventariar();

        $previo = DB::table('m03_backfill_legado_ledger')->where('clave_lote', $claveLote)->where('pasada', $pasada)->first();

        $conteos = DB::transaction(function () use ($pasada, $claveLote, $inventarioAntes) {
            $conteos = [
                'cargas_normalizadas' => 0,
                'intervalos_certificados' => 0,
                'cobertura_incompleta' => 0,
                'canonicas' => 0,
                'sombra' => 0,
                'revision_pendiente' => 0,
                'enlaces_declaracion' => 0,
            ];

            $cargas = DB::table('cargas_familiares')->orderBy('id')->get();
            $grupos = [];
            foreach ($cargas as $fila) {
                $norm = RunChileno::normalizar((string) $fila->run);
                if ($norm === '' || ! RunChileno::valido($norm)) {
                    continue;
                }
                $clave = $fila->socio_id.'|'.$norm;
                $fila->run_normalizado_calc = $norm;
                $grupos[$clave][] = $fila;
            }

            $refsBeneficio = DB::table('beneficios_solicitudes')
                ->whereNotNull('carga_id')
                ->pluck('carga_id')
                ->map(fn ($id) => (int) $id)
                ->flip();

            foreach ($grupos as $filas) {
                if (count($filas) === 1) {
                    $this->marcarCanonicaUnica($filas[0], $conteos);
                    $this->persistirRunNormalizado($filas[0], $conteos);

                    continue;
                }

                $this->resolverGrupoDuplicados($filas, $refsBeneficio, $conteos);
            }

            foreach (DB::table('cargas_familiares')->where('es_canonica', true)->orderBy('id')->get() as $fila) {
                $this->materializarVigencias((int) $fila->id, $conteos);
                $this->conciliarEnlacesDeclaracion((int) $fila->id, (string) $fila->run_normalizado, $conteos);
            }

            DB::table('m03_backfill_legado_ledger')->updateOrInsert(
                ['clave_lote' => $claveLote, 'pasada' => $pasada],
                [
                    'conteos' => json_encode($conteos, JSON_THROW_ON_ERROR),
                    'motor' => 'sqlite+transaccion',
                    'ejecutado_at' => now(),
                ]
            );

            return $conteos;
        });

        $idempotente = $previo !== null
            && json_encode($conteos) === json_encode(json_decode((string) $previo->conteos, true));

        return [
            'pasada' => $pasada,
            'inventario_antes' => $inventarioAntes,
            'conteos' => $conteos,
            'motor' => $motor,
            'idempotente' => $idempotente,
        ];
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private function marcarCanonicaUnica(object $fila, array &$conteos): void
    {
        if ($fila->es_canonica && $fila->carga_canonica_id === null) {
            return;
        }
        DB::table('cargas_familiares')->where('id', $fila->id)->update([
            'es_canonica' => true,
            'carga_canonica_id' => null,
            'updated_at' => now(),
        ]);
        $conteos['canonicas']++;
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private function persistirRunNormalizado(object $fila, array &$conteos): void
    {
        $norm = $fila->run_normalizado_calc ?? RunChileno::normalizar((string) $fila->run);
        if ($fila->run_normalizado === $norm) {
            return;
        }
        DB::table('cargas_familiares')->where('id', $fila->id)->update([
            'run_normalizado' => $norm,
            'updated_at' => now(),
        ]);
        $conteos['cargas_normalizadas']++;
    }

    /**
     * @param  list<object>  $filas
     * @param  \Illuminate\Support\Collection<int, int>  $refsBeneficio
     * @param  array<string, int>  $conteos
     */
    private function resolverGrupoDuplicados(array $filas, $refsBeneficio, array &$conteos): void
    {
        $nombres = array_unique(array_map(fn ($f) => mb_strtolower(trim((string) $f->nombre)), $filas));
        $conRef = array_values(array_filter($filas, fn ($f) => $refsBeneficio->has((int) $f->id)));

        if (count($nombres) > 1 && count($conRef) !== 1) {
            foreach ($filas as $fila) {
                $normAmb = $fila->run_normalizado_calc ?? RunChileno::normalizar((string) $fila->run);
                DB::table('cargas_familiares')->where('id', $fila->id)->update([
                    'es_canonica' => false,
                    'carga_canonica_id' => null,
                    'run_normalizado' => $normAmb,
                    'cobertura_historica' => 'pendiente_revision',
                    'updated_at' => now(),
                ]);
                if ($fila->run_normalizado !== $normAmb) {
                    $conteos['cargas_normalizadas']++;
                }
                DB::table('m03_carga_duplicado_revision')->updateOrInsert(
                    ['carga_id' => $fila->id],
                    [
                        'socio_id' => $fila->socio_id,
                        'run_normalizado' => $normAmb,
                        'estado' => 'REVISION_PENDIENTE',
                        'motivo' => 'RUN equivalente y nombre distinto sin respaldo único; fuera de clave canónica.',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $conteos['revision_pendiente']++;
            }

            return;
        }

        usort($filas, fn ($a, $b) => (int) $a->id <=> (int) $b->id);
        $canonica = $conRef[0] ?? $filas[0];
        if (count($conRef) === 1) {
            $canonica = $conRef[0];
        }

        $norm = $canonica->run_normalizado_calc ?? RunChileno::normalizar((string) $canonica->run);
        DB::table('cargas_familiares')->where('id', $canonica->id)->update([
            'es_canonica' => true,
            'carga_canonica_id' => null,
            'run_normalizado' => $norm,
            'updated_at' => now(),
        ]);
        $conteos['canonicas']++;
        $conteos['cargas_normalizadas']++;

        foreach ($filas as $fila) {
            if ((int) $fila->id === (int) $canonica->id) {
                continue;
            }
            $normSombra = $fila->run_normalizado_calc ?? RunChileno::normalizar((string) $fila->run);
            DB::table('cargas_familiares')->where('id', $fila->id)->update([
                'es_canonica' => false,
                'carga_canonica_id' => $canonica->id,
                'run_normalizado' => $normSombra,
                'cobertura_historica' => 'consolidada_sombra',
                'updated_at' => now(),
            ]);
            $conteos['sombra']++;
            if ($fila->run_normalizado !== $normSombra) {
                $conteos['cargas_normalizadas']++;
            }
        }
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private function materializarVigencias(int $cargaId, array &$conteos): void
    {
        $evidencias = DB::table('m03_legado_evidencia_vigencia')->where('carga_id', $cargaId)->get();
        foreach ($evidencias as $ev) {
            $existe = DB::table('carga_familiar_vigencias')
                ->where('carga_id', $cargaId)
                ->where('desde', $ev->desde)
                ->where('fuente', 'M03_BACKFILL_LEGADO')
                ->exists();
            if ($existe) {
                continue;
            }
            DB::table('carga_familiar_vigencias')->insert([
                'carga_id' => $cargaId,
                'desde' => $ev->desde,
                'hasta_exclusivo' => $ev->hasta_exclusivo,
                'fuente' => 'M03_BACKFILL_LEGADO',
                'estado_evidencia' => 'certificado',
                'resolucion_ref' => $ev->resolucion_ref,
                'identidad_version_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conteos['intervalos_certificados']++;
            DB::table('cargas_familiares')->where('id', $cargaId)->update([
                'cobertura_historica' => 'completa',
                'updated_at' => now(),
            ]);
        }

        if ($evidencias->isNotEmpty()) {
            return;
        }

        $carga = DB::table('cargas_familiares')->where('id', $cargaId)->first();
        if ($carga === null || ! in_array($carga->estado, ['vigente', 'programada'], true)) {
            return;
        }
        if ($carga->cobertura_historica === 'completa') {
            return;
        }

        if (DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->exists()) {
            return;
        }

        DB::table('cargas_familiares')->where('id', $cargaId)->update([
            'cobertura_historica' => 'incompleta',
            'updated_at' => now(),
        ]);
        $conteos['cobertura_incompleta']++;
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private function conciliarEnlacesDeclaracion(int $cargaId, string $runNorm, array &$conteos): void
    {
        if ($runNorm === '') {
            return;
        }
        $socioId = (int) DB::table('cargas_familiares')->where('id', $cargaId)->value('socio_id');
        $userId = (int) DB::table('socios')->where('id', $socioId)->value('user_id');
        $declaraciones = DB::table('incorporacion_cargas as ic')
            ->join('solicitudes_incorporacion as si', 'si.id', '=', 'ic.solicitud_incorporacion_id')
            ->where('si.user_id', $userId)
            ->select('ic.id as decl_id', 'ic.run', 'si.folio')
            ->get();

        foreach ($declaraciones as $decl) {
            $normDecl = RunChileno::normalizar((string) $decl->run);
            if ($normDecl !== $runNorm) {
                continue;
            }
            $existe = DB::table('m03_enlaces_declaracion_carga')
                ->where('incorporacion_carga_id', $decl->decl_id)
                ->where('carga_id', $cargaId)
                ->exists();
            if ($existe) {
                continue;
            }
            DB::table('m03_enlaces_declaracion_carga')->insert([
                'incorporacion_carga_id' => $decl->decl_id,
                'carga_id' => $cargaId,
                'resolucion_origen_ref' => 'INC|'.$decl->folio,
                'conciliado_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conteos['enlaces_declaracion']++;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function huellaEstado(): array
    {
        return [
            'cargas' => DB::table('cargas_familiares')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'vigencias' => DB::table('carga_familiar_vigencias')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'revision' => DB::table('m03_carga_duplicado_revision')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'enlaces' => DB::table('m03_enlaces_declaracion_carga')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            'beneficios_carga_id' => DB::table('beneficios_solicitudes')->whereNotNull('carga_id')->orderBy('id')->pluck('carga_id')->all(),
        ];
    }
}