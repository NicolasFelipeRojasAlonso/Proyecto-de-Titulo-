<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\M12BitacoraEvento;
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

class M05BeneficioNacimientoFlujoTest extends TestCase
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
        $this->socio->update([
            'fecha_habilitacion_beneficios' => now()->subYear()->toDateString(),
        ]);
        CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hija Demo',
            'run' => '22.222.222-2',
            'estado' => 'vigente',
        ]);
    }

    /**
     * @return array{base_version_id: int, regla_version_id: int, regla_id: int}
     */
    private function publicarNacimiento(int $baseClp = 400_000): array
    {
        Sanctum::actingAs($this->admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'BASE_NACIMIENTO',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->assertCreated()->json('data.regla_id');

        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base nacimiento',
                'base_clp' => $baseClp,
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
            'fuente_ref' => 'TEST-BASE',
            'motivo' => 'Base M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-base-pub'])->assertCreated();

        $navId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NACIMIENTO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated()->json('data.regla_id');

        $vNav = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->assertCreated()->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones/{$vNav['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'TEST-NAC',
            'motivo' => 'Nacimiento M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-nac-pub'])->assertCreated();

        return [
            'base_version_id' => (int) $vBase['version_id'],
            'regla_version_id' => (int) $vNav['version_id'],
            'regla_id' => (int) $navId,
        ];
    }

    private function publicarNuevaBaseClp(int $baseClp, string $fechaDesde = '2026-06-15'): void
    {
        Sanctum::actingAs($this->admin);
        $baseId = (int) DB::table('reglas_configuracion')->where('codigo', 'BASE_NACIMIENTO')->value('id');
        $vBase = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->assertCreated()->json('data');
        $this->patchJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}", [
            'revision_esperada' => 1,
            'datos' => [
                'concepto' => 'Base nacimiento revisada',
                'base_clp' => $baseClp,
                'moneda' => 'CLP',
                'periodo_inicio' => '2026-01-01',
                'periodo_fin_exclusivo' => '2027-01-01',
                'fuente_ref' => 'TEST-REV',
            ],
        ])->assertOk();
        $agenda = (int) DB::table('reglas_configuracion')->where('id', $baseId)->value('revision_agenda');
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vBase['version_id']}/publicar", [
            'revision_esperada' => 2,
            'revision_agenda_esperada' => $agenda,
            'fecha_desde' => $fechaDesde,
            'fuente_ref' => 'TEST-BASE-REV',
            'motivo' => 'Revisión base M05',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'm05-base-rev-'.$baseClp])->assertCreated();
    }

    #[Test]
    public function flujo_nacimiento_400k_veinte_porciento_80k(): void
    {
        $pub = $this->publicarNacimiento();
        Sanctum::actingAs($this->socioUser);

        $catalogo = $this->getJson('/api/socio/beneficios/catalogo')->assertOk()->json('data');
        $this->assertNotEmpty($catalogo);
        $this->assertSame('NACIMIENTO', $catalogo[0]['codigo']);

        $borrador = $this->postJson('/api/socio/beneficios/solicitudes', [
            'beneficio_codigo' => 'NACIMIENTO',
        ])->assertCreated()->json('data');
        $id = (int) $borrador['id'];
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');

        $actualizado = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => $borrador['revision'],
            'fecha_evento' => '2026-06-10',
            'carga_id' => $cargaId,
        ])->assertOk()->json('data');

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ])->assertCreated();

        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->assertOk()->json('data');
        $this->assertSame(80_000, $prev['calculo']['importe_redondeado_clp']);
        $this->assertSame(400_000, $prev['calculo']['base_clp']);

        $enviado = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $actualizado['revision'] + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
            'documento_ids' => $prev['documento_ids'],
        ], ['Idempotency-Key' => 'm05-envio-1'])->assertOk()->json('data');

        $this->assertSame('PENDIENTE', $enviado['estado']);
        $this->assertSame(80_000, $enviado['importe_calculado_clp']);
        $this->assertStringStartsWith('BEN-', $enviado['folio']);
        $this->assertTrue(M12BitacoraEvento::query()->where('modulo', 'M05')->where('accion', 'SOLICITUD_ENVIADA')->exists());
    }

    #[Test]
    public function regla_cambiada_antes_del_envio_exige_reconfirmar(): void
    {
        $this->publicarNacimiento();
        Sanctum::actingAs($this->socioUser);
        $borrador = $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data');
        $id = (int) $borrador['id'];
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
            'version_esperada' => $borrador['revision'],
            'fecha_evento' => '2026-06-10',
            'carga_id' => $cargaId,
        ])->json('data')['revision'];
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');

        $this->publicarNuevaBaseClp(500_000, '2026-06-01');
        Sanctum::actingAs($this->socioUser);

        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'm05-envio-regla-vieja'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'REGLA_CAMBIADA');
    }

    #[Test]
    public function expediente_confirmado_conserva_80k_tras_cambio_de_base(): void
    {
        $pub = $this->publicarNacimiento();
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');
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
        $folio = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
            'version_esperada' => $rev + 1,
            'regla_version_esperada_id' => $prev['regla_version_id'],
            'base_version_esperada_id' => $prev['base_version_id'],
        ], ['Idempotency-Key' => 'm05-primer-envio'])->json('data.folio');

        $this->publicarNuevaBaseClp(500_000, '2026-06-15');
        Sanctum::actingAs($this->socioUser);

        $expediente = $this->getJson("/api/socio/beneficios/solicitudes/{$id}")->json('data');
        $this->assertSame(80_000, $expediente['importe_calculado_clp']);
        $this->assertSame($folio, $expediente['folio']);
        $this->assertSame($pub['base_version_id'], $expediente['base_version_id']);
    }

    #[Test]
    public function otro_socio_no_accede_al_borrador(): void
    {
        $this->publicarNacimiento();
        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');

        $otro = User::query()->where('email', 'nuevo.socio@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($otro);
        $this->getJson("/api/socio/beneficios/solicitudes/{$id}")->assertStatus(404);
    }

    #[Test]
    public function duplicado_mismo_evento_y_carga(): void
    {
        $this->publicarNacimiento();
        Sanctum::actingAs($this->socioUser);
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');

        foreach (['primero', 'segundo'] as $clave) {
            $borrador = $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data');
            $id = (int) $borrador['id'];
            $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$id}", [
                'version_esperada' => 1,
                'fecha_evento' => '2026-07-01',
                'carga_id' => $cargaId,
            ])->json('data.revision');
            $this->postJson("/api/socio/beneficios/solicitudes/{$id}/documentos", [
                'proposito' => 'certificado_nacimiento',
                'archivo' => UploadedFile::fake()->create('cert.pdf', 10, 'application/pdf'),
            ]);
            $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")->json('data');
            $res = $this->postJson("/api/socio/beneficios/solicitudes/{$id}/enviar", [
                'version_esperada' => $rev + 1,
                'regla_version_esperada_id' => $prev['regla_version_id'],
                'base_version_esperada_id' => $prev['base_version_id'],
            ], ['Idempotency-Key' => $clave]);

            if ($clave === 'segundo') {
                $res->assertStatus(409)->assertJsonPath('code', 'OTORGAMIENTO_DUPLICADO');
            } else {
                $res->assertOk();
            }
        }
    }

    #[Test]
    public function base_no_vigente_sin_publicacion(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NACIMIENTO',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_NACIMIENTO',
        ])->assertCreated();

        Sanctum::actingAs($this->socioUser);
        $id = (int) $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data.id');
        $this->postJson("/api/socio/beneficios/solicitudes/{$id}/previsualizar")
            ->assertStatus(409)
            ->assertJsonPath('code', 'BASE_NO_VIGENTE');
    }
}