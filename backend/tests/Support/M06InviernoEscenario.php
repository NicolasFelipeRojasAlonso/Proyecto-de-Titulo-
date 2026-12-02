<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class M06InviernoEscenario
{
    public static function sembrarReglasInvierno(TestCase $t, User $admin): void
    {
        Sanctum::actingAs($admin);
        if (DB::table('reglas_configuracion')->where('codigo', 'BASE_INVIERNO_COMUN')->exists()) {
            return;
        }

        $baseId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_INVIERNO_COMUN',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base común invierno demo',
                'base_clp' => 334_173,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'PV-04-SINT',
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-BASE-INV',
            'motivo' => 'Base Invierno M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-base-inv-pub'])->assertCreated();

        $navId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'INVIERNO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        ])->assertCreated()->json('data.regla_id');

        $vNav = $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'MASIVO',
                'etiqueta' => 'Bono Invierno',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '15.0000',
                    'base_codigo' => 'BASE_INVIERNO_COMUN',
                    'redondeo_codigo' => 'HALF_UP',
                ],
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-INV',
            'motivo' => 'Regla Invierno M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-inv-pub'])->assertCreated();
    }

    public static function publicarNuevaBaseInvierno(TestCase $t, User $admin, int $baseClp): void
    {
        Sanctum::actingAs($admin);
        $baseId = (int) DB::table('reglas_configuracion')->where('codigo', 'BASE_INVIERNO_COMUN')->value('id');
        $agenda = (int) DB::table('reglas_configuracion')->where('id', $baseId)->value('revision_agenda');
        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $revVersion = (int) $vBase['revision'];
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => $revVersion,
            'datos' => [
                'concepto' => 'Base revisada',
                'base_clp' => $baseClp,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'PV-04-REV',
            ],
        ])->assertOk();
        $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => $revVersion + 1,
            'revision_agenda_esperada' => $agenda,
            'fecha_desde' => '2026-06-15',
            'fuente_ref' => 'TEST-BASE-REV',
            'motivo' => 'Revisión base M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-base-rev-'.uniqid()])->assertCreated();
    }
}