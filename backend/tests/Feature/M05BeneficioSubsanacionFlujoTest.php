<?php

namespace Tests\Feature;

use App\Models\BeneficioSolicitud;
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

class M05BeneficioSubsanacionFlujoTest extends TestCase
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
        M11EscenarioSynth::evidenciaActoPolitica(1041);
        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
    }

    private function publicarEscolaridad8pct(): int
    {
        Sanctum::actingAs($this->admin);
        $baseId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_ESCOLARIDAD',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->json('data.regla_id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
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
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'sub-base']);

        $escId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'ESCOLARIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->json('data.regla_id');
        $vEsc = $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '8.0000',
                    'base_codigo' => 'BASE_ESCOLARIDAD',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'elegibilidad' => ['edad_max_inclusive_anos' => 24, 'fecha_evaluacion_edad' => '2026-03-15'],
                'requisitos_documento' => ['certificado_alumno_regular'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vEsc['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST',
            'motivo' => 'Escolaridad 8%',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'sub-esc']);

        return (int) $vEsc['version_id'];
    }

    private function solicitudEscolaridadEnviada(): array
    {
        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hijo escolaridad',
            'run' => '19.888.888-8',
            'estado' => 'vigente',
            'fecha_nacimiento' => '2002-03-15',
        ])->id;

        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'ESCOLARIDAD'])->json('data.id');
        $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => 1,
            'carga_id' => $cargaId,
            'periodo_escolar' => '2026',
            'categoria_estudio' => 'superior',
            'fecha_referencia_regla' => '2026-03-15',
        ]);
        $docId = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_alumno_regular',
            'archivo' => UploadedFile::fake()->create('cert-v1.pdf', 8, 'application/pdf'),
        ])->json('data.documento_id');
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'sub-env'])->assertOk();

        $folio = BeneficioSolicitud::find($id)->folio;

        return ['id' => $id, 'folio' => $folio, 'regla_v' => (int) $prev['regla_version_id'], 'importe' => 32_000];
    }

    #[Test]
    public function escolaridad_observada_reenvio_preserva_regla_congelada_tras_publicacion_m14(): void
    {
        $reglaV1 = $this->publicarEscolaridad8pct();
        $exp = $this->solicitudEscolaridadEnviada();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$exp['id']}/tomar", ['revision_expediente_esperada' => 1]);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$exp['id']}/resolver", [
            'decision' => 'observar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Certificado ilegible en borde derecho',
            'mensaje_socio' => 'Adjunte certificado de alumno regular legible.',
        ], ['Idempotency-Key' => 'sub-obs'])->assertOk();

        $escId = (int) DB::table('reglas_configuracion')->where('codigo', 'ESCOLARIDAD')->value('id');
        $vNew = $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones")->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vNew['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'modalidad' => 'INDIVIDUAL',
                'calculo' => [
                    'metodo' => 'PORCENTAJE_BASE',
                    'tasa_pct' => '99.0000',
                    'base_codigo' => 'BASE_ESCOLARIDAD',
                    'redondeo_codigo' => 'HALF_UP',
                ],
                'elegibilidad' => ['edad_max_inclusive_anos' => 24, 'fecha_evaluacion_edad' => '2026-03-15'],
                'requisitos_documento' => ['certificado_alumno_regular'],
                'requiere_carga' => true,
                'otorgamiento_unidad' => 'PERIODO_ESCOLAR',
            ],
        ]);
        $this->postJson("/api/directorio/configuracion/reglas/{$escId}/versiones/{$vNew['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-06-01',
            'fuente_ref' => 'TEST-99',
            'motivo' => 'No debe afectar expediente observado',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'sub-pub99']);

        Sanctum::actingAs($this->socioUser);
        $docSub = $this->postJson("/api/socio/beneficios/solicitudes/{$exp['id']}/subsanacion/documentos", [
            'proposito' => 'certificado_alumno_regular',
            'archivo' => UploadedFile::fake()->create('cert-v2.pdf', 8, 'application/pdf'),
        ])->json('data.documento_id');

        $reenvio = $this->postJson("/api/socio/beneficios/solicitudes/{$exp['id']}/reenviar", [
            'revision_expediente_esperada' => 1,
            'evidencia_declaracion_id' => 1041,
            'declaracion_subsanacion' => true,
            'documento_ids' => [$docSub],
        ], ['Idempotency-Key' => 'sub-re'])->assertOk()->json('data');

        $this->assertSame($exp['folio'], BeneficioSolicitud::find($exp['id'])->folio);
        $this->assertSame('PENDIENTE', $reenvio['estado']);
        $this->assertSame(2, $reenvio['revision_expediente']);
        $this->assertSame(32_000, (int) $reenvio['importe_calculado_clp']);
        $this->assertSame($reglaV1, (int) $reenvio['regla_version_id']);
        $this->assertSame($reglaV1, (int) BeneficioSolicitud::find($exp['id'])->regla_version_id);

        $this->postJson("/api/socio/beneficios/solicitudes/{$exp['id']}/reenviar", [
            'revision_expediente_esperada' => 2,
            'evidencia_declaracion_id' => 1041,
            'declaracion_subsanacion' => true,
            'documento_ids' => [$docSub],
        ], ['Idempotency-Key' => 'sub-re'])->assertOk()->json('data');

        $this->postJson("/api/socio/beneficios/solicitudes/{$exp['id']}/reenviar", [
            'revision_expediente_esperada' => 1,
            'evidencia_declaracion_id' => 1041,
            'declaracion_subsanacion' => true,
            'documento_ids' => [$docSub],
        ], ['Idempotency-Key' => 'sub-obs'])->assertStatus(422);

        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $this->postJson("/api/socio/beneficios/solicitudes/{$exp['id']}/reenviar", [
            'revision_expediente_esperada' => 2,
            'evidencia_declaracion_id' => 1041,
            'declaracion_subsanacion' => true,
            'documento_ids' => [$docSub],
        ], ['Idempotency-Key' => 'sub-ajena'])->assertNotFound();
    }
}