<?php

namespace Tests\Feature;

use App\Models\M01RecuperacionAsistidaCaso;
use App\Models\User;
use App\Services\M01\M01CorreoSimService;
use App\Services\M01\M01EnlaceAccesoService;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M01RecuperacionAsistidaCpTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCIA = 92016;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
        $this->seed(DemoBienestarSeeder::class);
        $this->seed(M11CatalogoSeeder::class);
        $politica = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politica);
        M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
    }

    private function headers(string $clave): array
    {
        return ['Idempotency-Key' => $clave];
    }

  private function titularActivo(): User
    {
        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        M11EscenarioSynth::evidenciaActoRecuperacionAsistida(self::EVIDENCIA, $user->id);

        return $user;
    }

    #[Test]
    public function cp16_flujo_completo_contacto_verificado(): void
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);
        $titular = $this->titularActivo();
        $v = M11EscenarioSynth::versionControl();

        $abrir = $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", [
            'version_control' => $v,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Pérdida de acceso al correo institucional',
        ], $this->headers('cp16-abrir-1'))->assertCreated();

        $casoId = (int) $abrir->json('id');
        $nuevo = 'nuevo.contacto.cp16@ejemplo.cl';

        $this->postJson(
            "/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida/{$casoId}/resolver",
            ['version_control' => $v, 'contacto_email' => $nuevo],
            $this->headers('cp16-resolver-1'),
        )->assertOk()->assertJsonPath('estado', 'RESUELTO');

        $correo = app(M01CorreoSimService::class);
        $token = $correo->ultimoTokenParaDestinatario($nuevo, M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA);
        $this->assertNotEmpty($token);

        $this->postJson('/api/auth/recuperacion-asistida/previsualizar', ['token' => $token])->assertOk();
        $this->postJson('/api/auth/recuperacion-asistida/confirmar', [
            'token' => $token,
            'password' => 'ClaveAsistida9',
            'password_confirmation' => 'ClaveAsistida9',
        ])->assertNoContent();

        $titular->refresh();
        $this->assertSame($nuevo, $titular->email);
        $this->assertNotNull($titular->email_verified_at);
        $this->assertSame('activa', $titular->m01_estado_cuenta);
    }

    #[Test]
    public function cp16_idempotencia_abrir_no_duplica_caso(): void
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);
        $titular = $this->titularActivo();
        $v = M11EscenarioSynth::versionControl();
        $payload = [
            'version_control' => $v,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Motivo idempotente',
        ];

        $r1 = $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", $payload, $this->headers('cp16-idem'))->assertCreated();
        $r2 = $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", $payload, $this->headers('cp16-idem'))->assertStatus(201);
        $this->assertSame($r1->json('id'), $r2->json('id'));
        $this->assertSame(1, M01RecuperacionAsistidaCaso::query()->where('titular_user_id', $titular->id)->count());
    }

    #[Test]
    public function cp16_sin_permiso_ni_evidencia_bloquea(): void
    {
        $titular = $this->titularActivo();
        $v = M11EscenarioSynth::versionControl();

        $politicaId = (int) \Illuminate\Support\Facades\DB::table('acceso_control')->where('id', 1)->value('politica_vigente_id');
        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');
        ['user' => $sinPermiso] = M11EscenarioSynth::ocuparCupo(4, 'revisor.cp16@synth', 'DIRECTIVO_REF');
        Sanctum::actingAs($sinPermiso);

        $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", [
            'version_control' => $v,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Intento sin permiso',
        ], $this->headers('cp16-sin-permiso'))->assertForbidden();

        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", [
            'version_control' => $v,
            'evidencia_id' => 99999,
            'motivo' => 'Sin evidencia válida',
        ], $this->headers('cp16-sin-evidencia'))->assertStatus(409);
    }

    #[Test]
    public function cp16_suspendida_conserva_bloqueo_tras_confirmar(): void
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);
        $titular = $this->titularActivo();
        $titular->forceFill(['m01_estado_cuenta' => 'suspendida'])->save();
        $v = M11EscenarioSynth::versionControl();

        $abrir = $this->postJson("/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida", [
            'version_control' => $v,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Recuperación cuenta suspendida',
        ], $this->headers('cp16-susp-abrir'))->assertCreated();
        $casoId = (int) $abrir->json('id');
        $nuevo = 'suspendida.cp16@ejemplo.cl';

        $this->postJson(
            "/api/directorio/seguridad/cuentas/{$titular->id}/recuperacion-asistida/{$casoId}/resolver",
            ['version_control' => $v, 'contacto_email' => $nuevo],
            $this->headers('cp16-susp-res'),
        )->assertOk();

        $token = app(M01CorreoSimService::class)->ultimoTokenParaDestinatario(
            $nuevo,
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
        );
        $this->postJson('/api/auth/recuperacion-asistida/confirmar', [
            'token' => $token,
            'password' => 'ClaveSuspensa9',
            'password_confirmation' => 'ClaveSuspensa9',
        ])->assertNoContent();

        $titular->refresh();
        $this->assertSame('suspendida', $titular->m01_estado_cuenta);
        $this->assertSame($nuevo, $titular->email);

        $this->postJson('/api/auth/login', [
            'email' => $nuevo,
            'password' => 'ClaveSuspensa9',
            'sesion_web' => false,
        ])->assertStatus(422);
    }

    #[Test]
    public function cp16_titular_presidencia_requiere_procedimiento_m11(): void
    {
        $presidente = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        M11EscenarioSynth::evidenciaActoRecuperacionAsistida(self::EVIDENCIA, $presidente->id);
        Sanctum::actingAs($presidente);

        $this->postJson("/api/directorio/seguridad/cuentas/{$presidente->id}/recuperacion-asistida", [
            'version_control' => M11EscenarioSynth::versionControl(),
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Intento sobre titular Presidencia',
        ], $this->headers('cp16-pres'))->assertForbidden();
    }
}