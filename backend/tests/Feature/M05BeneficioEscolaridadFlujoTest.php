<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioEscolaridadFlujoTest extends TestCase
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
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
    }

    private function publicarEscolaridad(): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_ESCOLARIDAD',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base escolaridad',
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
            'fuente_ref' => 'TEST-BASE-ESC',
            'motivo' => 'Base escolaridad',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-esc-base'])->assertCreated();

        $escId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'ESCOLARIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated()->json('data.regla_id');

        $vEsc = $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'etiqueta' => 'Escolaridad',
                'referencia_devengo' => 'PRIMERA_QUINCENA_ABRIL',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '8.0000',
                    'base_codigo' => 'BASE_ESCOLARIDAD',
                    'criterio_periodo' => 'FECHA_REFERENCIA',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'elegibilidad' => [
                    'edad_max_inclusive_anos' => 24,
                    'fecha_evaluacion_edad' => '2026-03-15',
                ],
                'requisitos_documento' => ['certificado_alumno_regular'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
            ],
        ])->assertOk();

        $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-ESC',
            'motivo' => 'Escolaridad M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-esc-pub'])->assertCreated();
    }

  private function cargaEdad24(): int
    {
        return (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hijo 24',
            'run' => '19.999.999-9',
            'estado' => 'vigente',
            'fecha_nacimiento' => '2002-03-15',
        ])->id;
    }

    #[Test]
    public function escolaridad_8pct_32k_limite_24_inclusive(): void
    {
        $this->publicarEscolaridad();
        Sanctum::actingAs($this->socioUser);
        $cargaId = $this->cargaEdad24();

        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ESCOLARIDAD'])->assertCreated()->json('data.id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'periodo_escolar' => '2026',
            'categoria_estudio' => 'superior',
            'carga_id' => $cargaId,
            'fecha_referencia_regla' => '2026-03-15',
        ])->assertOk()->json('data.revision');

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_alumno_regular',
            'archivo' => UploadedFile::fake()->create('alumno.pdf', 10, 'application/pdf'),
        ])->assertCreated();

        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->assertOk()->json('data');
        $this->assertSame(32_000, $prev['calculo']['importe_redondeado_clp']);

        $enviado = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => $prev['documento_ids'],
        ], ['Idempotency-Key' => 'esc-env-1'])->assertOk()->json('data');

        $this->assertSame('PENDIENTE', $enviado['estado']);
        $this->assertSame(32_000, $enviado['importe_calculado_clp']);
    }

    #[Test]
    public function escolaridad_rechaza_sin_certificado(): void
    {
        $this->publicarEscolaridad();
        Sanctum::actingAs($this->socioUser);
        $cargaId = $this->cargaEdad24();
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ESCOLARIDAD'])->json('data.id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'periodo_escolar' => '2026',
            'categoria_estudio' => 'basica',
            'carga_id' => $cargaId,
            'fecha_referencia_regla' => '2026-03-15',
        ])->json('data.revision');
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'esc-sin-doc'])->assertStatus(422);
    }

    #[Test]
    public function escolaridad_rechaza_mayor_24_anos(): void
    {
        $this->publicarEscolaridad();
        Sanctum::actingAs($this->socioUser);
        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hijo 25',
            'run' => '18.888.888-8',
            'estado' => 'vigente',
            'fecha_nacimiento' => '2001-03-14',
        ])->id;

        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ESCOLARIDAD'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'periodo_escolar' => '2026',
            'categoria_estudio' => 'superior',
            'carga_id' => $cargaId,
            'fecha_referencia_regla' => '2026-03-15',
        ])->assertStatus(422);
    }
}