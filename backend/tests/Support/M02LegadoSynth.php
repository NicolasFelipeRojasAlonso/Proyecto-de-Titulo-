<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

final class M02LegadoSynth
{
    public const LOTE = 'M02-LEGADO-TEST';

    public static function sembrarLoteCompleto(): void
    {
        $a = DB::table('m02_socios_legado_staging')->insertGetId([
            'clave_lote' => self::LOTE,
            'socio_id_preservar' => 91001,
            'folio_incorporacion' => 'INC-LEG-01',
            'run' => '14.111.222-3',
            'nombre' => 'Legado Uno',
            'email' => 'legado.uno@ejemplo.cl',
            'fecha_ingreso' => '2018-03-01',
            'fecha_habilitacion' => '2018-09-01',
            'fecha_cese' => null,
            'grado' => 'Grado 10',
            'calidad_contractual' => 'planta',
            'tiene_evidencia_intervalo' => true,
            'procesado' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('m02_socios_legado_cargas_staging')->insert([
            'staging_socio_id' => $a,
            'nombre' => 'Carga Legado',
            'run' => '15.222.333-4',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('m02_socios_legado_staging')->insert([
            'clave_lote' => self::LOTE,
            'socio_id_preservar' => 91002,
            'folio_incorporacion' => 'INC-LEG-02',
            'run' => '14.111.222-3',
            'nombre' => 'Legado Duplicado RUN',
            'email' => 'legado.dup@ejemplo.cl',
            'fecha_ingreso' => '2019-01-01',
            'fecha_habilitacion' => '2019-07-01',
            'fecha_cese' => null,
            'grado' => 'Grado 8',
            'calidad_contractual' => 'contrata',
            'tiene_evidencia_intervalo' => false,
            'procesado' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}