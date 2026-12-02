<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioFallecimientoFlujoTest extends TestCase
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
        M11EscenarioSynth::evidenciaActoPolitica(101);

        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
    }

    private function publicarFallecimiento(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_FALLECIMIENTO_FAMILIAR',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base fallecimiento',
                'base_clp' => 400_000,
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
            'fuente_ref' => 'TEST-BASE-FALL',
            'motivo' => 'Base fallecimiento',
            'evidencia_id' => 101,
        ], ['Idempotency-Key' => 'm05-fall-base'])->assertCreated();

        $benId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'FALLECIMIENTO_FAMILIAR',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated()->json('data.regla_id');

        $vBen = $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Fallecimiento familiar',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '25.0000',
                    'base_codigo' => 'BASE_FALLECIMIENTO_FAMILIAR',
                    'criterio_periodo' => 'FECHA_EVENTO',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'requisitos_documento' => ['certificado_defuncion'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'EVENTO',
            ],
        ])->assertOk();

        $this->postJson("/api/directorio/configuracion/reglas/{$benId}/versiones/{$vBen['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-FALL',
            'motivo' => 'Fallecimiento M05',
            'evidencia_id' => 101,
        ], ['Idempotency-Key' => 'm05-fall-pub'])->assertCreated();
    }

    private function sembrarVigenciaM03(int $cargaId, string $desde, ?string $hasta = null): void
    {
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $cargaId,
            'desde' => $desde,
            'hasta_exclusivo' => $hasta,
            'fuente' => 'M03_SYNTH',
            'resolucion_ref' => 'RES-E2E',
            'identidad_version_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function fallecimiento_25pct_con_vigencia_m03_y_baja_posterior(): void
    {
        $this->publicarFallecimiento();
        Sanctum::actingAs($this->socioUser);

        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Carga con baja',
            'run' => '17.777.777-7',
            'estado' => 'baja',
        ])->id;
        $this->sembrarVigenciaM03($cargaId, '2020-01-01', '2026-08-01');

        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR'])->assertCreated()->json('data.id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-15',
            'carga_id' => $cargaId,
        ])->assertOk()->json('data.revision');

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_defuncion',
            'archivo' => UploadedFile::fake()->create('defuncion.pdf', 10, 'application/pdf'),
        ])->assertCreated();

        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->assertOk()->json('data');
        $this->assertSame(100_000, $prev['calculo']['importe_redondeado_clp']);

        $enviado = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => $prev['documento_ids'],
        ], ['Idempotency-Key' => 'fall-env-1'])->assertOk()->json('data');

        $this->assertSame(100_000, $enviado['importe_calculado_clp']);
        $eleg = json_decode((string) DB::table('beneficios_solicitudes')->where('id', $id)->value('elegibilidad'), true);
        $this->assertSame('VIGENTE_ACREDITADA', $eleg['m03_vigencia']['codigo'] ?? null);
    }

    #[Test]
    public function fallecimiento_rechaza_carga_ajena(): void
    {
        $this->publicarFallecimiento();
        $otro = Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'nuevo.socio@ejemplo.cl'))->firstOrFail();
        $cargaAjena = (int) CargaFamiliar::query()->create([
            'socio_id' => $otro->id,
            'nombre' => 'Ajena',
            'run' => '16.666.666-6',
            'estado' => 'vigente',
        ])->id;
        $this->sembrarVigenciaM03($cargaAjena, '2020-01-01', null);

        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-15',
            'carga_id' => $cargaAjena,
        ])->assertStatus(422);
    }

    #[Test]
    public function fallecimiento_sin_historial_m03_explicito(): void
    {
        $this->publicarFallecimiento();
        Sanctum::actingAs($this->socioUser);
        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Sin historial',
            'run' => '15.555.555-5',
            'estado' => 'vigente',
        ])->id;

        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-06-15',
            'carga_id' => $cargaId,
        ])->assertStatus(422);
    }
}