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
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M05BeneficioVotacionColegiadaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $comite2;

    private Socio $socio;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Config::set('bienestar.m05.pv03_colegiada_sintetica', true);
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::vincularRolCupo($politicaId, 7, 'FUNCIONAL_REF');
        foreach (['beneficios.solicitud.revisar', 'beneficios.solicitud.resolver', 'beneficios.solicitud.votar'] as $perm) {
            M11EscenarioSynth::concederRolPermiso($politicaId, 'FUNCIONAL_REF', $perm, 'COMITE');
        }
        $this->admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $this->comite2 = M11EscenarioSynth::ocuparCupo(7, 'comite2@peralillo.demo', 'FUNCIONAL_REF')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);
        M11EscenarioSynth::evidenciaActoPolitica(1041);
        $socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socio = Socio::query()->where('user_id', $socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
    }

    private function publicarEscolaridad(): void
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
                'concepto' => 'Base',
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
        ], ['Idempotency-Key' => 'ben11-base']);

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
            'motivo' => 'Escolaridad',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'ben11-esc']);
    }

    private function expedienteEnRevision(): int
    {
        $cargaId = (int) CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hijo escolaridad',
            'run' => '19.888.888-8',
            'estado' => 'vigente',
            'fecha_nacimiento' => '2002-03-15',
        ])->id;

        $socioUser = User::query()->findOrFail($this->socio->user_id);
        Sanctum::actingAs($socioUser);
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
            'archivo' => UploadedFile::fake()->create('cert.pdf', 8, 'application/pdf'),
        ])->json('data.documento_id');
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $prev['revision'],
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => [$docId],
        ], ['Idempotency-Key' => 'ben11-env'])->assertOk();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 1])->assertOk();
        $this->assertSame('COLEGIADA_SYNTH', BeneficioSolicitud::find($id)->modalidad_resolucion);

        return $id;
    }

  #[Test]
    public function voto_duplicado_en_misma_revision_devuelve_409(): void
    {
        $this->publicarEscolaridad();
        $id = $this->expedienteEnRevision();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 1,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'v1'])->assertCreated();
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 1,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'v1b'])->assertStatus(409);
    }

    #[Test]
    public function socio_sin_permiso_votar_devuelve_403(): void
    {
        $this->publicarEscolaridad();
        $id = $this->expedienteEnRevision();
        Sanctum::actingAs(User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail());
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 1,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'v-socio'])->assertForbidden();
    }

    #[Test]
    public function aprobacion_revision_2_exige_votos_propios_sin_reusar_revision_1(): void
    {
        $this->publicarEscolaridad();
        $id = $this->expedienteEnRevision();
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 1,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'r1-a']);
        Sanctum::actingAs($this->comite2);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 1,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'r1-b'])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'observar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Observación BEN-11',
            'mensaje_socio' => 'Corrija certificado.',
        ], ['Idempotency-Key' => 'obs-r1'])->assertOk();

        $socioUser = User::query()->findOrFail($this->socio->user_id);
        Sanctum::actingAs($socioUser);
        $docSub = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/subsanacion/documentos", [
            'proposito' => 'certificado_alumno_regular',
            'archivo' => UploadedFile::fake()->create('cert2.pdf', 8, 'application/pdf'),
        ])->json('data.documento_id');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/reenviar", [
            'revision_expediente_esperada' => 1,
            'evidencia_declaracion_id' => 1041,
            'declaracion_subsanacion' => true,
            'documento_ids' => [$docSub],
        ], ['Idempotency-Key' => 'reenv'])->assertOk();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/tomar", ['revision_expediente_esperada' => 2])->assertOk();

        $det = $this->getJson("/api/directorio/beneficios/solicitudes/{$id}")->json('data.votacion');
        $this->assertSame(0, $det['favorables_revision_vigente']);
        $rev1Hist = collect($det['historial_por_revision'])->firstWhere('revision_expediente', 1);
        $this->assertCount(2, $rev1Hist['votos'] ?? []);

        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 2,
            'causal' => 'Acta sintética intento',
            'mensaje_socio' => 'Aprobación',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-fail'])->assertStatus(409);

        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 2,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'r2-a'])->assertCreated();
        Sanctum::actingAs($this->comite2);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/votar", [
            'revision_expediente_esperada' => 2,
            'posicion' => 'favor',
            'evidencia_acta_id' => 100,
        ], ['Idempotency-Key' => 'r2-b'])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 2,
            'causal' => 'Acta sintética BEN-11',
            'mensaje_socio' => 'Beneficio aprobado tras subsanación.',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-ok'])->assertOk();

        $this->assertDatabaseCount('m09_entregas_beneficio', 1);
        $this->postJson("/api/directorio/beneficios/solicitudes/{$id}/resolver", [
            'decision' => 'aprobar',
            'revision_expediente_esperada' => 1,
            'causal' => 'Reintento obsoleto',
            'mensaje_socio' => 'No debe aplicar',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'apr-old'])->assertStatus(409);
    }
}