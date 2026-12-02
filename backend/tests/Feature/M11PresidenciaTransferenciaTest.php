<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\M11EventoAuditoria;
use App\Models\User;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M11PresidenciaTransferenciaTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCIA = 91002;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoBienestarSeeder::class);
    }

    private function headers(string $clave): array
    {
        return ['Idempotency-Key' => $clave];
    }

    private function escenarioPresidencia(): array
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        ['user' => $titular] = M11EscenarioSynth::ocuparCupo(1, 'titular.pres@synth', 'ADMIN_COMITE');

        return compact('politicaId', 'titular');
    }

    #[Test]
    public function acc_05_revisor_no_puede_transferir_presidencia(): void
    {
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::ocuparCupo(1, 'presidente.acc05@synth', 'ADMIN_COMITE');

        M11EscenarioSynth::vincularRolCupo($politicaId, 4, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');
        ['user' => $revisor] = M11EscenarioSynth::ocuparCupo(4, 'revisor.acc05@synth', 'DIRECTIVO_REF');

        $sucesor = User::factory()->create(['rol' => RolUsuario::Directorio]);
        M11EscenarioSynth::marcarCuentaVerificada($sucesor);
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA, $sucesor->id);

        Sanctum::actingAs($revisor);
        $this->postJson('/api/directorio/seguridad/presidencia/transferir', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'usuario_sucesor_id' => $sucesor->id,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Intento desde revisor',
        ], $this->headers('acc05-revisor'))->assertForbidden();
    }

    #[Test]
    public function acc_06_sucesor_con_plaza_libera_su_cupo(): void
    {
        ['titular' => $titular, 'politicaId' => $politicaId] = $this->escenarioPresidencia();

        M11EscenarioSynth::vincularRolCupo($politicaId, 5, 'DIRECTIVO_REF');
        M11EscenarioSynth::concederRolPermiso($politicaId, 'DIRECTIVO_REF', 'socios.ficha.consultar', 'COMITE');

        ['user' => $sucesor] = M11EscenarioSynth::ocuparCupo(5, 'sucesor.plaza5@synth', 'DIRECTIVO_REF');
        M11EscenarioSynth::marcarCuentaVerificada($sucesor);
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA, $sucesor->id);

        Sanctum::actingAs($titular);
        $v = M11EscenarioSynth::versionControl();
        $this->postJson('/api/directorio/seguridad/presidencia/transferir', [
            'version_control' => $v,
            'usuario_sucesor_id' => $sucesor->id,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Transferencia con liberación cupo 5',
        ], $this->headers('acc06-transfer'))
            ->assertOk()
            ->assertJsonPath('data.cupo', 1)
            ->assertJsonPath('data.cupo_liberado', 5)
            ->assertJsonPath('data.usuario_id', $sucesor->id);

        $this->assertSame($sucesor->id, (int) DB::table('cupos_directivos')->where('numero', 1)->value('usuario_vigente_id'));
        $this->assertNull(DB::table('cupos_directivos')->where('numero', 5)->value('usuario_vigente_id'));
        $this->assertSame(0, DB::table('usuario_rol')
            ->join('ocupaciones_directivas as o', 'o.id', '=', 'usuario_rol.ocupacion_id')
            ->where('o.usuario_id', $sucesor->id)
            ->whereNull('usuario_rol.revocado_at')
            ->where('o.cupo_numero', 5)
            ->count());
        $this->assertNotNull(DB::table('usuario_rol')
            ->join('ocupaciones_directivas as o', 'o.id', '=', 'usuario_rol.ocupacion_id')
            ->where('o.usuario_id', $sucesor->id)
            ->whereNull('usuario_rol.revocado_at')
            ->where('o.cupo_numero', 1)
            ->value('usuario_rol.rol_id'));
    }

    #[Test]
    public function acc_07_rollback_si_falla_auditoria(): void
    {
        ['titular' => $titular] = $this->escenarioPresidencia();
        $sucesor = User::factory()->create(['rol' => RolUsuario::Directorio, 'email' => 'sucesor.rollback@synth']);
        M11EscenarioSynth::marcarCuentaVerificada($sucesor);
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA, $sucesor->id);

        $titularIdAntes = (int) DB::table('cupos_directivos')->where('numero', 1)->value('usuario_vigente_id');
        $versionAntes = M11EscenarioSynth::versionControl();

        M11EventoAuditoriaRegistro::forzarFalloEnPruebas(true);
        try {
            Sanctum::actingAs($titular);
            $this->postJson('/api/directorio/seguridad/presidencia/transferir', [
                'version_control' => $versionAntes,
                'usuario_sucesor_id' => $sucesor->id,
                'evidencia_id' => self::EVIDENCIA,
                'motivo' => 'Falla auditoría transferencia',
            ], $this->headers('acc07-audit'))->assertStatus(500);
        } finally {
            M11EventoAuditoriaRegistro::forzarFalloEnPruebas(false);
        }

        $this->assertSame($titularIdAntes, (int) DB::table('cupos_directivos')->where('numero', 1)->value('usuario_vigente_id'));
        $this->assertSame($versionAntes, M11EscenarioSynth::versionControl());
        $this->assertSame(0, M11EventoAuditoria::query()->count());
    }

    #[Test]
    public function titular_saliente_reintento_idempotente_respetando_autorizacion_actual(): void
    {
        ['titular' => $titular] = $this->escenarioPresidencia();
        $sucesor = User::factory()->create(['rol' => RolUsuario::Directorio]);
        M11EscenarioSynth::marcarCuentaVerificada($sucesor);
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA, $sucesor->id);

        Sanctum::actingAs($titular);
        $v = M11EscenarioSynth::versionControl();
        $payload = [
            'version_control' => $v,
            'usuario_sucesor_id' => $sucesor->id,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Primera transferencia',
        ];

        $this->postJson('/api/directorio/seguridad/presidencia/transferir', $payload, $this->headers('idem-pres'))
            ->assertOk();

        $this->postJson('/api/directorio/seguridad/presidencia/transferir', $payload, $this->headers('idem-pres'))
            ->assertForbidden();
    }

    #[Test]
    public function sucesor_sin_cuenta_verificada_rechazado(): void
    {
        ['titular' => $titular] = $this->escenarioPresidencia();
        $sucesor = User::factory()->create(['rol' => RolUsuario::Directorio, 'email_verified_at' => null]);
        M11EscenarioSynth::evidenciaActoPresidencia(self::EVIDENCIA, $sucesor->id);

        Sanctum::actingAs($titular);
        $this->postJson('/api/directorio/seguridad/presidencia/transferir', [
            'version_control' => M11EscenarioSynth::versionControl(),
            'usuario_sucesor_id' => $sucesor->id,
            'evidencia_id' => self::EVIDENCIA,
            'motivo' => 'Cuenta no verificada',
        ], $this->headers('no-verif'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'ESTADO_INVALIDO');
    }
}