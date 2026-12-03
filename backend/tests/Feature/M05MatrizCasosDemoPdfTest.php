<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\M09EntregaBeneficio;
use App\Models\Socio;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

/**
 * Matriz PDF M05: BEN-01…02, BEN-05 (huecos locales); demás casos en clases *FlujoTest* referenciadas en docs.
 */
class M05MatrizCasosDemoPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $socioUser;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);

        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socioUser->forceFill(['password' => bcrypt('socio123')])->save();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hija Matriz',
            'run' => '22.333.444-5',
            'estado' => 'vigente',
        ]);
    }

    #[Test]
    public function ben_01_catalogo_muestra_cerrado_sin_postulacion(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_NAVIDAD_BEN01',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base navidad demo',
                'base_clp' => 50_000,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST',
            ],
        ])->assertOk();
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Base BEN-01',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben01-base'])->assertCreated();

        $navId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->assertCreated()->json('data.regla_id');
        $vNav = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Navidad BEN-01',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben01-nav-pub'])->assertCreated();

        M05NacimientoEscenario::publicarReglasNacimientoSoloSiFaltan($this, $this->admin);

        $this->postJson(
            "/api/directorio/configuracion/reglas/{$navId}/cierres",
            [
                'revision_agenda_esperada' => 1,
                'fecha_desde' => '2026-12-01',
                'causal' => 'BEN-01 cierre navidad',
                'evidencia_id' => 100,
            ],
            ['Idempotency-Key' => 'ben01-cierre'],
        )->assertCreated();

        Sanctum::actingAs($this->socioUser);
        $cats = $this->getJson('/api/socio/beneficios/catalogo?fecha_referencia=2026-12-15')->json('data');
        $nav = collect($cats)->firstWhere('codigo', 'NAVIDAD');
        $nac = collect($cats)->firstWhere('codigo', 'NACIMIENTO');
        $this->assertNotNull($nav);
        $this->assertSame('CERRADO', $nav['estado_efectivo']);
        $this->assertFalse($nav['puede_postular']);
        $this->assertNotNull($nac);
        $this->assertSame('VIGENTE', $nac['estado_efectivo']);
        $this->assertTrue($nac['puede_postular']);
        $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NAVIDAD'])->assertStatus(422);
    }

    #[Test]
    public function ben_02_carencia_dia_anterior_bloquea_dia_habilitacion_permite(): void
    {
        M05NacimientoEscenario::publicarReglasNacimientoSoloSiFaltan($this, $this->admin);
        $habilitacion = ReglasReembolso::fechaHabilitacionBeneficios($this->socio->fecha_ingreso);
        $this->socio->update(['fecha_habilitacion_beneficios' => $habilitacion->toDateString()]);

        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');
        Sanctum::actingAs($this->socioUser);

        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $diaAntes = $habilitacion->copy()->subDay()->toDateString();
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => $diaAntes,
            'carga_id' => $cargaId,
        ])->assertOk();
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'ben02-antes'])->assertStatus(422);

        $id2 = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id2}", [
            'version_esperada' => 1,
            'fecha_evento' => $habilitacion->toDateString(),
            'carga_id' => $cargaId,
        ])->json('data.revision');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id2}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert2.pdf', 10, 'application/pdf'),
        ]);
        $prev2 = $this->postJson("/api/socio/beneficios/solicitudes/{$id2}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id2}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev2['regla_version_id'],
            'base_version_esperada_id' => $prev2['base_version_id'],
        ], ['Idempotency-Key' => 'ben02-habilita'])->assertOk()->assertJsonPath('data.estado', 'PENDIENTE');
    }

    #[Test]
    public function ben_05_nacimiento_m03_incompleto_envia_bloquea_aprobacion_sin_m09(): void
    {
        M05NacimientoEscenario::publicarReglasNacimientoSoloSiFaltan($this, $this->admin);
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');
        $this->assertSame(0, DB::table('carga_familiar_vigencias')->where('carga_id', $cargaId)->count());

        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-10',
            'carga_id' => $cargaId,
        ])->json('data.revision');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'ben05-env'])->assertOk()->assertJsonPath('data.estado', 'PENDIENTE');

        $eleg = json_decode((string) DB::table('beneficios_solicitudes')->where('id', $id)->value('elegibilidad'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($eleg['vinculo_m03_indeterminado'] ?? false);
        $this->assertStringContainsString('trazabilidad M03', (string) ($eleg['incertidumbre_m03'] ?? ''));

        Sanctum::actingAs($this->admin);
        $revExp = (int) DB::table('beneficios_solicitudes')->where('id', $id)->value('revision_expediente');
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", [
            'revision_expediente_esperada' => $revExp,
        ])->assertOk();
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $revExp,
            'causal' => 'Intento aprobación con vínculo M03 incompleto',
            'mensaje_socio' => 'Expediente en revisión por acreditación de carga.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben05-apr'])->assertStatus(422);
        $this->assertSame(0, M09EntregaBeneficio::query()->count());

        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $cargaId,
            'desde' => '2020-01-01',
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'identidad_version_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => $revExp,
            'causal' => 'Acta tras vigencia M03 acreditada',
            'mensaje_socio' => 'Beneficio aprobado.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben05-apr-2'])->assertOk();
        $this->assertSame(1, M09EntregaBeneficio::query()->count());
    }
}