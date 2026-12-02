<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\M11EventoAuditoria;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11CupoCicloApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function adminOperador(): User
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'admin.cupos@synth.test', 'ADMIN_COMITE');

        return $admin;
    }

    private function headers(string $clave = 'idem-test'): array
    {
        return ['Idempotency-Key' => $clave];
    }

    #[Test]
    public function usuario_sin_permiso_seguridad_no_asigna(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');
        ['user' => $sinSeguridad] = M11EscenarioSynth::ocuparCupo(3, 'sin.seguridad@synth', 'DIRECTIVO_REF');

        Sanctum::actingAs($sinSeguridad);
        $this->postJson('/api/directorio/seguridad/cupos/4/asignar', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'usuario_id' => User::factory()->create(['rol' => RolUsuario::Directorio])->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Intento sin permiso',
            'evidencia_id' => 91001,
        ], ['Idempotency-Key' => 'forbidden'])
            ->assertForbidden();
    }

    #[Test]
    public function listado_cupos_con_version_y_contadores(): void
    {
        Sanctum::actingAs($this->adminOperador());

        $this->getJson('/api/directorio/seguridad/cupos')
            ->assertOk()
            ->assertJsonPath('meta.version_control', 1)
            ->assertJsonCount(7, 'data');
    }

    #[Test]
    public function ciclo_completo_asignar_habilitar_suspender_revocar_y_reasignar(): void
    {
        $admin = $this->adminOperador();
        Sanctum::actingAs($admin);

        $candidato = User::factory()->create([
            'email' => 'cupo3.synth@test',
            'rol' => RolUsuario::Directorio,
        ]);

        $v = M11EscenarioSynth::versionControl();
        $politicaId = (int) DB::table('acceso_control')->value('politica_vigente_id');
        M11EscenarioSynth::vincularRolCupo($politicaId, 3, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        $asignar = $this->postJson('/api/directorio/seguridad/cupos/3/asignar', [
            'version_control' => $v,
            'usuario_id' => $candidato->id,
            'desde_at' => now('UTC')->subHour()->toIso8601String(),
            'motivo' => 'Designación de prueba',
            'evidencia_id' => 1001,
        ], $this->headers('asignar-c3'))->assertCreated();

        $ocupacionId = $asignar->json('data.ocupacion_id');
        $v = (int) $asignar->json('data.version_control');

        $this->postJson('/api/directorio/seguridad/cupos/3/habilitar', [
            'version_control' => $v,
            'ocupacion_id' => $ocupacionId,
            'roles_codigos' => ['DIRECTIVO_REF'],
            'motivo' => 'Habilitación de prueba',
            'evidencia_id' => 1002,
        ], $this->headers('hab-c3'))->assertOk();

        Sanctum::actingAs($candidato);
        $this->getJson('/api/auth/me')->assertJsonFragment(['codigo' => 'socios.ficha.consultar']);

        Sanctum::actingAs($admin);
        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/3/suspender', [
            'version_control' => $v,
            'ocupacion_id' => $ocupacionId,
            'motivo' => 'Suspensión temporal',
        ], $this->headers('susp-c3'))->assertOk();

        Sanctum::actingAs($candidato);
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);

        Sanctum::actingAs($admin);
        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/3/habilitar', [
            'version_control' => $v,
            'ocupacion_id' => $ocupacionId,
            'roles_codigos' => ['DIRECTIVO_REF'],
            'motivo' => 'Reactivación',
            'evidencia_id' => 1003,
        ], $this->headers('rehab-c3'))->assertOk();

        Sanctum::actingAs($candidato);
        $this->getJson('/api/auth/me')->assertJsonFragment(['codigo' => 'socios.ficha.consultar']);

        Sanctum::actingAs($admin);
        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/3/revocar', [
            'version_control' => $v,
            'ocupacion_id' => $ocupacionId,
            'motivo' => 'Término de designación',
        ], $this->headers('rev-c3'))->assertOk();

        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/3/asignar', [
            'version_control' => $v,
            'usuario_id' => User::factory()->create(['rol' => RolUsuario::Directorio])->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Reasignación',
            'evidencia_id' => 1004,
        ], $this->headers('asignar-c3-b'))->assertCreated();
    }

    #[Test]
    public function contiende_por_ultima_plaza_y_version(): void
    {
        Sanctum::actingAs($this->adminOperador());
        $u1 = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $u2 = User::factory()->create(['rol' => RolUsuario::Directorio]);

        $v = M11EscenarioSynth::versionControl();
        $payload = [
            'version_control' => $v,
            'usuario_id' => $u1->id,
            'desde_at' => now('UTC')->subMinute()->toIso8601String(),
            'motivo' => 'Carrera cupo 7',
            'evidencia_id' => 2001,
        ];

        $this->postJson('/api/directorio/seguridad/cupos/7/asignar', $payload, $this->headers('c7-a'))->assertCreated();
        $payload['version_control'] = M11EscenarioSynth::versionControl();
        $payload['usuario_id'] = $u2->id;
        $this->postJson('/api/directorio/seguridad/cupos/7/asignar', $payload, $this->headers('c7-b'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'CUPO_OCUPADO');
    }

    #[Test]
    public function mismo_usuario_en_dos_plazas_rechazado(): void
    {
        Sanctum::actingAs($this->adminOperador());
        $usuario = User::factory()->create(['rol' => RolUsuario::Directorio]);

        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/5/asignar', [
            'version_control' => $v,
            'usuario_id' => $usuario->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Primera plaza',
            'evidencia_id' => 3001,
        ], $this->headers('c5'))->assertCreated();

        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/6/asignar', [
            'version_control' => $v,
            'usuario_id' => $usuario->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Segunda plaza',
            'evidencia_id' => 3002,
        ], $this->headers('c6'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'USUARIO_CON_CUPO');
    }

    #[Test]
    public function expiracion_exacta_libera_plaza_en_siguiente_asignar(): void
    {
        Sanctum::actingAs($this->adminOperador());
        $limite = now('UTC')->setMicrosecond(0);
        $usuario = User::factory()->create(['rol' => RolUsuario::Directorio]);

        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/4/asignar', [
            'version_control' => $v,
            'usuario_id' => $usuario->id,
            'desde_at' => $limite->copy()->subDay()->toIso8601String(),
            'hasta_at' => $limite->toIso8601String(),
            'motivo' => 'Vigencia acotada',
            'evidencia_id' => 4001,
        ], $this->headers('c4'))->assertCreated();

        $this->travelTo($limite->copy()->addSecond());
        app(\App\Services\M11\Cupos\ReconciliarOcupacionesVencidasService::class)->ejecutar($limite->copy()->addSecond());
        $v = M11EscenarioSynth::versionControl();
        $nuevo = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $this->postJson('/api/directorio/seguridad/cupos/4/asignar', [
            'version_control' => $v,
            'usuario_id' => $nuevo->id,
            'desde_at' => $limite->copy()->addSecond()->toIso8601String(),
            'motivo' => 'Tras expiración',
            'evidencia_id' => 4002,
        ], $this->headers('c4b'))->assertCreated();
    }

    #[Test]
    public function cupo_uno_protegido_de_mutaciones(): void
    {
        Sanctum::actingAs($this->adminOperador());
        $this->postJson('/api/directorio/seguridad/cupos/1/asignar', [
            'version_control' => 1,
            'usuario_id' => User::factory()->create()->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Intento inválido',
        ], $this->headers('c1'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'ESTADO_INVALIDO');
    }

    #[Test]
    public function idempotencia_misma_clave_y_conflicto_con_payload_distinto(): void
    {
        Sanctum::actingAs($this->adminOperador());
        $u = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $v = M11EscenarioSynth::versionControl();

        $r1 = $this->postJson('/api/directorio/seguridad/cupos/2/asignar', [
            'version_control' => $v,
            'usuario_id' => $u->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Idem',
            'evidencia_id' => 5001,
        ], $this->headers('idem-2'))->assertCreated();

        $r2 = $this->postJson('/api/directorio/seguridad/cupos/2/asignar', [
            'version_control' => $v,
            'usuario_id' => $u->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Idem',
            'evidencia_id' => 5001,
        ], $this->headers('idem-2'))->assertCreated();

        $this->assertSame($r1->json('data.ocupacion_id'), $r2->json('data.ocupacion_id'));
        $this->assertSame(1, M11MutacionIdempotencia::query()->where('clave', 'idem-2')->count());

        $this->postJson('/api/directorio/seguridad/cupos/2/asignar', [
            'version_control' => $v,
            'usuario_id' => $u->id,
            'desde_at' => now('UTC')->toIso8601String(),
            'motivo' => 'Otro motivo',
            'evidencia_id' => 5001,
        ], $this->headers('idem-2'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'IDEMPOTENCIA_CONFLICTO');
    }

    #[Test]
    public function rollback_si_falla_auditoria(): void
    {
        M11EventoAuditoriaRegistro::forzarFalloEnPruebas(true);
        try {
            Sanctum::actingAs($this->adminOperador());
            $u = User::factory()->create(['rol' => RolUsuario::Directorio]);
            $v = M11EscenarioSynth::versionControl();

            $this->postJson('/api/directorio/seguridad/cupos/6/asignar', [
                'version_control' => $v,
                'usuario_id' => $u->id,
                'desde_at' => now('UTC')->toIso8601String(),
                'motivo' => 'Falla auditoría',
                'evidencia_id' => 6001,
            ], $this->headers('fail-audit'))->assertStatus(500);

            $this->assertNull(DB::table('cupos_directivos')->where('numero', 6)->value('ocupacion_vigente_id'));
            $this->assertSame(0, M11EventoAuditoria::query()->count());
        } finally {
            M11EventoAuditoriaRegistro::forzarFalloEnPruebas(false);
        }
    }

    #[Test]
    public function suspender_retira_permisos_directivos_pero_cartola_propia_sigue(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        ['user' => $admin] = M11EscenarioSynth::ocuparCupo(1, 'admin.susp.dual@synth.test', 'ADMIN_COMITE');

        M11EscenarioSynth::vincularRolCupo($politicaId, 6, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        ['user' => $dual, 'ocupacion_id' => $ocId] = M11EscenarioSynth::ocuparCupo(
            6,
            'dual.cupo6@synth.test',
            'DIRECTIVO_REF',
            rolLegacy: RolUsuario::Directorio,
        );
        M11EscenarioSynth::asegurarSocio($dual);

        Sanctum::actingAs($admin);
        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/cupos/6/suspender', [
            'version_control' => $v,
            'ocupacion_id' => $ocId,
            'motivo' => 'Suspender directivo con socio',
        ], $this->headers('susp-dual'))->assertOk();

        Sanctum::actingAs($dual);
        $this->getJson('/api/auth/me')->assertJsonPath('capacidades_m11.permisos', []);
        $this->getJson('/api/socio/cartola')->assertOk();
    }
}