<?php

namespace Tests\Feature;

use App\Models\M12BitacoraEvento;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M14ConfiguracionFlujoTest extends TestCase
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

    private function sembrarBaseYBeneficio(): array
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'GRADO_15',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")
            ->assertCreated()
            ->json('data');

        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'DEMO-CFG-12',
            'motivo' => 'Base demostración',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'pub-base-v1'])->assertCreated();

        $navId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->assertCreated()->json('data.regla_id');

        $vNav = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")
            ->assertCreated()
            ->json('data');

        return [
            'base_id' => $baseId,
            'navidad_id' => $navId,
            'version_nav' => $vNav,
        ];
    }

    #[Test]
    public function simulacion_navidad_con_base_sintetica(): void
    {
        $ctx = $this->sembrarBaseYBeneficio();
        Sanctum::actingAs($this->admin);

        $sim = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}/simular",
            ['fecha_evaluacion' => '2026-06-15'],
        )->assertOk()->json('data.calculo');

        $this->assertSame(401004, $sim['base_clp']);
        $this->assertSame('12.5000', $sim['tasa_pct']);
        $this->assertSame('50125.5000', $sim['importe_exacto_clp']);
        $this->assertSame(50126, $sim['importe_redondeado_clp']);
    }

    #[Test]
    public function base_no_vigente_sin_publicacion(): void
    {
        Sanctum::actingAs($this->admin);
        $navId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->assertCreated()->json('data.regla_id');
        $vNav = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->json('data');

        $sim = $this->postJson(
            "/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/simular",
            ['fecha_evaluacion' => '2026-06-15'],
        )->assertOk()->json('data');

        $this->assertContains('BASE_NO_VIGENTE', $sim['motivos']);
    }

    #[Test]
    public function publicacion_futura_y_cambio_en_fecha_efectiva(): void
    {
        $ctx = $this->sembrarBaseYBeneficio();
        Sanctum::actingAs($this->admin);

        $pub = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2027-06-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'Navidad programada',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'demo-navidad-v2-2027'],
        )->assertCreated()->json('data');

        $this->assertSame('PROGRAMADA', $pub['estado_efectivo']);

        $lista = $this->getJson('/api/directorio/configuracion/reglas?clase=BENEFICIO&fecha_referencia=2027-05-01')->json('data.0');
        $this->assertSame('PROGRAMADA', $lista['estado_efectivo']);

        $listaVig = $this->getJson('/api/directorio/configuracion/reglas?clase=BENEFICIO&fecha_referencia=2027-06-15')->json('data.0');
        $this->assertSame('VIGENTE', $listaVig['estado_efectivo']);
    }

    #[Test]
    public function revision_obsoleta_y_sin_permiso(): void
    {
        $ctx = $this->sembrarBaseYBeneficio();
        Sanctum::actingAs($this->admin);

        $this->patchJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}",
            [
                'revision_esperada' => 1,
                'datos' => ['calculo' => ['tasa_pct' => '12.0000']],
            ],
        )->assertOk();

        $this->patchJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}",
            [
                'revision_esperada' => 1,
                'datos' => ['calculo' => ['tasa_pct' => '11.0000']],
            ],
        )->assertStatus(409)->assertJsonPath('code', 'VERSION_OBSOLETA');

        $socio = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($socio);
        $this->getJson('/api/directorio/configuracion/reglas')->assertForbidden();
    }

    #[Test]
    public function publicacion_registra_m12_en_misma_transaccion(): void
    {
        $ctx = $this->sembrarBaseYBeneficio();
        Sanctum::actingAs($this->admin);

        $antes = M12BitacoraEvento::query()->where('accion', 'REGLA_PUBLICADA')->count();

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2027-01-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'Publicación auditoría',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'pub-audit'],
        )->assertCreated();

        $this->assertSame($antes + 1, M12BitacoraEvento::query()->where('accion', 'REGLA_PUBLICADA')->count());
    }

    #[Test]
    public function cancelar_programacion_futura(): void
    {
        $ctx = $this->sembrarBaseYBeneficio();
        Sanctum::actingAs($this->admin);

        $pub = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_nav']['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2027-12-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'Agenda futura',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'pub-agenda'],
        )->assertCreated()->json('data');

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/programaciones/{$pub['programacion_id']}/cancelar",
            [
                'revision_agenda_esperada' => 1,
                'causal' => 'Ajuste de calendario demo',
            ],
        )->assertOk();

        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'PROGRAMACION_CANCELADA')->count());
    }
}