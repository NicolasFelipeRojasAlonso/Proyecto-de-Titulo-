<?php

namespace Tests\Feature;

use App\Models\M11MutacionIdempotencia;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use App\Services\M12\M12BitacoraEscritor;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M14ConfiguracionPublicacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);
    }

    /**
     * @return array{navidad_id: int, version_id: int, revision_agenda: int}
     */
    private function navidadConBase(): array
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'GRADO_15',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');
        $vb = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vb['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'DEMO-CFG-12',
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'pub-base-cfg08'])->assertCreated();

        $navId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->assertCreated()->json('data.regla_id');
        $vn = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');

        return [
            'navidad_id' => $navId,
            'version_id' => (int) $vn['version_id'],
            'revision_agenda' => 0,
        ];
    }

    private function segundaVersionNavidad(int $navidadId): array
    {
        Sanctum::actingAs($this->admin);
        $vn2 = $this->postJson("/api/directorio/configuracion/reglas/{$navidadId}/versiones")->assertCreated()->json('data');
        $agenda = (int) DB::table('reglas_configuracion')->where('id', $navidadId)->value('revision_agenda');

        return ['version2_id' => (int) $vn2['version_id'], 'revision_agenda' => $agenda];
    }

    #[Test]
    public function cfg_08_dos_publicaciones_mismo_codigo_y_dia_un_solo_hito(): void
    {
        $ctx = $this->navidadConBase();
        Sanctum::actingAs($this->admin);
        $fecha = '2028-07-01';

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => $ctx['revision_agenda'],
                'fecha_desde' => $fecha,
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'CFG-08 primera',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'cfg08-a'],
        )->assertCreated();

        $v2 = $this->segundaVersionNavidad($ctx['navidad_id']);
        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$v2['version2_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => $v2['revision_agenda'],
                'fecha_desde' => $fecha,
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'CFG-08 segunda',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'cfg08-b'],
        )->assertStatus(409)->assertJsonPath('code', 'FECHA_OCUPADA');

        $hitos = DB::table('configuracion_programaciones')
            ->where('regla_id', $ctx['navidad_id'])
            ->where('fecha_desde', $fecha)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->count();
        $this->assertSame(1, $hitos);
    }

    #[Test]
    public function cfg_09_reintento_identico_conserva_resultado(): void
    {
        $ctx = $this->navidadConBase();
        Sanctum::actingAs($this->admin);
        $payload = [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2028-08-01',
            'fuente_ref' => 'DEMO-CFG-12',
            'motivo' => 'CFG-09 idem',
            'evidencia_id' => 100,
        ];
        $r1 = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            $payload,
            ['Idempotency-Key' => 'cfg09-idem'],
        )->assertCreated();
        $r2 = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            $payload,
            ['Idempotency-Key' => 'cfg09-idem'],
        )->assertCreated();

        $this->assertSame($r1->json('data.programacion_id'), $r2->json('data.programacion_id'));
        $this->assertSame(1, M11MutacionIdempotencia::query()->where('clave', 'cfg09-idem')->count());
        $this->assertSame(1, DB::table('configuracion_programaciones')
            ->where('regla_id', $ctx['navidad_id'])
            ->where('fecha_desde', '2028-08-01')
            ->whereNull('cancelada_at')
            ->count());
    }

    #[Test]
    public function cfg_11_payload_distinto_misma_clave_idempotencia_conflicto(): void
    {
        $ctx = $this->navidadConBase();
        Sanctum::actingAs($this->admin);
        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2028-09-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'CFG-11 A',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'cfg11-key'],
        )->assertCreated();

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 1,
                'fecha_desde' => '2028-09-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'CFG-11 B distinto',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'cfg11-key'],
        )->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCIA_CONFLICTO');
    }

    #[Test]
    public function cfg_11_fallo_auditoria_revierte_publicacion_y_agenda(): void
    {
        $ctx = $this->navidadConBase();
        Sanctum::actingAs($this->admin);
        $agendaAntes = (int) DB::table('reglas_configuracion')->where('id', $ctx['navidad_id'])->value('revision_agenda');
        $progAntes = DB::table('configuracion_programaciones')->where('regla_id', $ctx['navidad_id'])->count();
        $auditAntes = M12BitacoraEvento::query()->where('accion', 'REGLA_PUBLICADA')->count();

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson(
                "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
                [
                    'revision_esperada' => 1,
                    'revision_agenda_esperada' => $agendaAntes,
                    'fecha_desde' => '2028-10-01',
                    'fuente_ref' => 'DEMO-CFG-12',
                    'motivo' => 'CFG-11 rollback',
                    'evidencia_id' => 100,
                ],
                ['Idempotency-Key' => 'cfg11-audit-fail'],
            )->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $this->assertSame('BORRADOR', DB::table('configuracion_versiones')->where('id', $ctx['version_id'])->value('estado'));
        $this->assertSame($agendaAntes, (int) DB::table('reglas_configuracion')->where('id', $ctx['navidad_id'])->value('revision_agenda'));
        $this->assertSame($progAntes, DB::table('configuracion_programaciones')->where('regla_id', $ctx['navidad_id'])->count());
        $this->assertSame($auditAntes, M12BitacoraEvento::query()->where('accion', 'REGLA_PUBLICADA')->count());
    }
}