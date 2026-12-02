<?php

namespace Tests\Support;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class M03LegadoSynth
{
    /**
     * Siembra escenario EA2 legado con duplicados y referencias antes del backfill.
     *
     * @return array{socio_id: int, carga_certificada_id: int, carga_solo_estado_id: int, carga_ambigua_a: int, carga_ambigua_b: int, carga_con_beneficio_id: int}
     */
    public static function sembrarDuplicadosLegado(Socio $socio): array
    {
        $cargaCert = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Elena Certificada',
            'run' => '18.765.432-7',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);
        DB::table('m03_legado_evidencia_vigencia')->insert([
            'carga_id' => $cargaCert->id,
            'desde' => '2024-01-01',
            'hasta_exclusivo' => null,
            'fuente_ref' => 'RES-MUN-LEG-001',
            'resolucion_ref' => 'ACTO|LEG-001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cargaSoloEstado = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Hijo Solo Estado',
            'run' => '15.876.540-3',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);

        $cargaDupA = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Formato Punto',
            'run' => '16.012.345-1',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);
        $cargaDupB = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Formato Punto',
            'run' => '160123451',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);

        $cargaAmbA = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Nombre Distinto A',
            'run' => '12.345.678-5',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);
        $cargaAmbB = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Nombre Distinto B',
            'run' => '123456785',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);

        $cargaBenef = CargaFamiliar::query()->create([
            'socio_id' => $socio->id,
            'nombre' => 'Referencia BEN',
            'run' => '20.000.000-5',
            'estado' => 'vigente',
            'revision_identidad' => 1,
        ]);

        return [
            'socio_id' => $socio->id,
            'carga_certificada_id' => $cargaCert->id,
            'carga_solo_estado_id' => $cargaSoloEstado->id,
            'carga_dup_a' => $cargaDupA->id,
            'carga_dup_b' => $cargaDupB->id,
            'carga_ambigua_a' => $cargaAmbA->id,
            'carga_ambigua_b' => $cargaAmbB->id,
            'carga_con_beneficio_id' => $cargaBenef->id,
        ];
    }
}