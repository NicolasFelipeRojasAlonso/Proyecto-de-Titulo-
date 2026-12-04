<?php

namespace Tests\Support;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class M06NavidadEscenario
{
    public static function sembrarReglasNavidad(TestCase $t, User $admin): void
    {
        Sanctum::actingAs($admin);

        $baseId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_NAVIDAD_COMUN',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base común Navidad demo',
                'base_clp' => 401_004,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'PV-NAV-SINT',
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-BASE-NAV',
            'motivo' => 'Base Navidad M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-base-nav-pub'])->assertCreated();

        $navId = $t->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_PORCENTAJE',
        ])->assertCreated()->json('data.regla_id');

        $vNav = $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');
        $t->patchJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'MASIVO',
                'etiqueta' => 'Bono Navidad',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '12.5000',
                    'base_codigo' => 'BASE_NAVIDAD_COMUN',
                    'redondeo_codigo' => 'HALF_UP',
                ],
            ],
        ])->assertOk();

        $t->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-NAV',
            'motivo' => 'Regla Navidad M06',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm06-nav-pub'])->assertCreated();
    }
}