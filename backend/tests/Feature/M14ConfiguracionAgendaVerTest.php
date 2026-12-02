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

class M14ConfiguracionAgendaVerTest extends TestCase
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
     * @return array{navidad_id: int, version_id: int}
     */
    private function navidadPublicadaVigenteHoy(): array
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
        ], ['Idempotency-Key' => 'ver-base'])->assertCreated();

        $navId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->assertCreated()->json('data.regla_id');
        $vn = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->json('data');

        return ['navidad_id' => $navId, 'version_id' => $vn['version_id']];
    }

    #[Test]
    public function ver_01_vispera_y_dia_de_activacion_futura(): void
    {
        $ctx = $this->navidadPublicadaVigenteHoy();
        Sanctum::actingAs($this->admin);

        $pub = $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2027-03-15',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'VER-01',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver01-pub'],
        )->assertCreated()->json('data');

        $antes = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2027-03-14')
            ->assertOk()
            ->json('data');
        $this->assertSame('PROGRAMADA', $antes['estado_efectivo']);

        $dia = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2027-03-15')
            ->assertOk()
            ->json('data');
        $this->assertSame('VIGENTE', $dia['estado_efectivo']);
        $this->assertSame($pub['numero'], $dia['version_vigente_numero']);
    }

    #[Test]
    public function ver_02_publicacion_efectiva_hoy(): void
    {
        $ctx = $this->navidadPublicadaVigenteHoy();
        Sanctum::actingAs($this->admin);

        $hoy = now('America/Santiago')->toDateString();

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => $hoy,
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'VER-02',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver02-hoy'],
        )->assertCreated();

        $lista = $this->getJson('/api/directorio/configuracion/reglas?clase=BENEFICIO&fecha_referencia='.$hoy)
            ->assertOk()
            ->json('data.0');
        $this->assertSame('VIGENTE', $lista['estado_efectivo']);
    }

    #[Test]
    public function ver_03_cierre_historial_y_reactivacion_consulta(): void
    {
        $ctx = $this->navidadPublicadaVigenteHoy();
        Sanctum::actingAs($this->admin);

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/versiones/{$ctx['version_id']}/publicar",
            [
                'revision_esperada' => 1,
                'revision_agenda_esperada' => 0,
                'fecha_desde' => '2026-06-01',
                'fuente_ref' => 'DEMO-CFG-12',
                'motivo' => 'VER-03 vigente',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver03-vig'],
        )->assertCreated();

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$ctx['navidad_id']}/cierres",
            [
                'revision_agenda_esperada' => 1,
                'fecha_desde' => '2027-01-01',
                'causal' => 'Fin beneficio demo',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ver03-cierre'],
        )->assertCreated();

        $this->assertSame(1, M12BitacoraEvento::query()->where('accion', 'REGLA_CERRADA')->count());

        $vigenteAntes = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2026-12-31')
            ->json('data.estado_efectivo');
        $this->assertSame('VIGENTE', $vigenteAntes);

        $inactiva = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'].'?fecha_referencia=2027-01-01')
            ->json('data.estado_efectivo');
        $this->assertSame('INACTIVA', $inactiva);

        $historial = $this->getJson('/api/directorio/configuracion/reglas/'.$ctx['navidad_id'])->json('data.versiones');
        $this->assertGreaterThanOrEqual(1, count($historial));
        $this->assertTrue(collect($historial)->contains(fn ($v) => $v['estado'] === 'PUBLICADA'));
    }
}