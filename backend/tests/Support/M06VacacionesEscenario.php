<?php

namespace Tests\Support;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class M06VacacionesEscenario
{
    public const DECRETO_REF = 'DEC-VAC-2026-01';

    public const UNIDAD = 'Salud Municipal';

    public const PERIODO = '2026-01';

    public static function sembrarReglasVacaciones(TestCase $t, User $admin): void
    {
        Sanctum::actingAs($admin);

        if (\Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'GRADO_15')->doesntExist()) {
            $baseId = $t->postJson('/api/directorio/configuracion/reglas', [
                'codigo' => 'GRADO_15',
                'clase' => 'BASE',
                'esquema_codigo' => 'BASE_GRADO',
            ])->assertCreated()->json('data.regla_id');

            $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
            $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
                'revision_esperada' => 1,
                'datos' => [
                    'concepto' => 'Grado 15 demo Vacaciones',
                    'base_clp' => 401_004,
                    'moneda' => 'CLP',
                    'periodo_inicio' => '2026-01-01',
                    'periodo_fin_exclusivo' => '2027-01-01',
                    'fuente_ref' => 'PV-VAC-SINT',
                ],
            ])->assertOk();

            $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
                'revision_esperada' => 2,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2026-01-01',
                'fuente_ref' => 'TEST-GRADO15-VAC',
                'motivo' => 'Base Grado 15 Vacaciones',
                'evidencia_id' => 100,
            ], ['Idempotency-Key' => 'm06-grado15-vac'])->assertCreated();
        }

        if (\Illuminate\Support\Facades\DB::table('reglas_configuracion')->where('codigo', 'VACACIONES')->exists()) {
            return;
        }

        $vacId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'VACACIONES',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        ])->assertCreated()->json('data.regla_id');

        $vVac = $t->postJson("/api/directorio/configuracion/reglas/{$vacId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$vacId}/versiones/{$vVac['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Vacaciones',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '15.0000',
                    'base_codigo' => 'GRADO_15',
                    'redondeo_codigo' => 'HALF_UP',
                ],
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$vacId}/versiones/{$vVac['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-VAC',
            'motivo' => 'Regla Vacaciones M05/M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-vac-pub'])->assertCreated();
    }
}