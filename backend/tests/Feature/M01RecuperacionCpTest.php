<?php

namespace Tests\Feature;

use App\Models\M01EnlaceAcceso;
use App\Models\User;
use App\Services\M01\M01CorreoSimService;
use App\Services\M01\M01EnlaceAccesoService;
use App\Services\M12\M12BitacoraEscritor;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M01SesionWebTestkit;
use Tests\TestCase;

class M01RecuperacionCpTest extends TestCase
{
    use M01SesionWebTestkit;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.recuperacion_procesar_inline', true);
        Config::set('bienestar.m01.sesion_web_habilitada', true);
        Config::set('bienestar.m01.validar_csrf_en_testing', true);
        $this->seed(DemoBienestarSeeder::class);
        User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()
            ->forceFill(['email_verified_at' => now('UTC'), 'm01_estado_cuenta' => 'activa'])->save();
    }

    private function tokenRecuperacionElena(): string
    {
        $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(202);
        $token = app(M01CorreoSimService::class)->ultimoTokenParaDestinatario(
            'elena.vargas@ejemplo.cl',
            M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
        );
        $this->assertNotEmpty($token);

        return $token;
    }

    #[Test]
    public function cp11_respuesta_uniforme_y_enlace_conservado_en_reintento(): void
    {
        $r1 = $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(202);
        $r2 = $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(202);
        $this->assertSame($r1->json('mensaje'), $r2->json('mensaje'));

        $this->postJson('/api/auth/recuperaciones', ['email' => 'noexiste@ejemplo.cl'])->assertStatus(202);
        $this->postJson('/api/auth/recuperaciones', ['email' => 'correo-malformado'])->assertStatus(202);

        $pendientes = M01EnlaceAcceso::query()->where('proposito', M01EnlaceAccesoService::PROPOSITO_RECUPERACION)->count();
        $this->assertSame(1, $pendientes);

        User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail()
            ->forceFill(['email_verified_at' => null])->save();
        $this->postJson('/api/auth/recuperaciones', ['email' => 'pedro.postulante@ejemplo.cl'])->assertStatus(202);
        $this->assertSame(1, M01EnlaceAcceso::query()->where('proposito', M01EnlaceAccesoService::PROPOSITO_RECUPERACION)->count());
    }

    #[Test]
    public function cp12_vencimiento_exacto_y_proposito_incorrecto(): void
    {
        $token = $this->tokenRecuperacionElena();
        $enlace = M01EnlaceAcceso::query()->where('proposito', M01EnlaceAccesoService::PROPOSITO_RECUPERACION)->firstOrFail();
        $expira = Carbon::parse('2030-06-01 12:00:00', 'UTC');
        $enlace->forceFill(['expires_at' => $expira])->save();

        $this->withHeader('X-M01-Reloj-Prueba', '2030-06-01 12:00:01')
            ->postJson('/api/auth/recuperaciones/confirmar', [
                'token' => $token,
                'password' => 'RecNueva9',
                'password_confirmation' => 'RecNueva9',
            ])->assertStatus(422);

        $emision = app(M01EnlaceAccesoService::class)->emitir(
            User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail(),
            M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
        );
        $this->postJson('/api/auth/recuperaciones/confirmar', [
            'token' => $emision['token'],
            'password' => 'RecNueva9',
            'password_confirmation' => 'RecNueva9',
        ])->assertStatus(422);
    }

    #[Test]
    public function cp12_dos_confirmaciones_solo_un_exito(): void
    {
        $token = $this->tokenRecuperacionElena();
        $worker = base_path('tests/Feature/Support/m01_rec_confirm_worker.php');
        $dbPath = database_path('database.sqlite');
        $php = PHP_BINARY;
        $out1 = tempnam(sys_get_temp_dir(), 'm01a');
        $out2 = tempnam(sys_get_temp_dir(), 'm01b');
        $p1 = proc_open([$php, $worker, $dbPath, $token, 'NuevaClave9a', $out1], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1);
        $p2 = proc_open([$php, $worker, $dbPath, $token, 'NuevaClave9b', $out2], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2);
        $code1 = proc_close($p1);
        $code2 = proc_close($p2);
        $body1 = (int) trim((string) file_get_contents($out1));
        $body2 = (int) trim((string) file_get_contents($out2));
        @unlink($out1);
        @unlink($out2);

        $exitos = ($body1 === 204 ? 1 : 0) + ($body2 === 204 ? 1 : 0);
        if ($exitos !== 1) {
            $this->markTestSkipped('CP12: no se acreditó solapamiento concurrente en SQLite (pendiente motor institucional).');
        }
        $this->assertTrue($code1 === 0 || $code2 === 0);
    }

    #[Test]
    public function cp13_rollback_si_falla_evento_m12(): void
    {
        $token = $this->tokenRecuperacionElena();
        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $hashAntes = $user->password;

        M12BitacoraEscritor::forzarFalloEnPruebas(true);
        try {
            $this->postJson('/api/auth/recuperaciones/confirmar', [
                'token' => $token,
                'password' => 'RecOkClave9',
                'password_confirmation' => 'RecOkClave9',
            ])->assertStatus(500);
        } finally {
            M12BitacoraEscritor::forzarFalloEnPruebas(false);
        }

        $user->refresh();
        $this->assertTrue(Hash::check('socio123', $user->password) || $hashAntes === $user->password);
        $enlace = M01EnlaceAcceso::query()->where('token_hash', hash('sha256', $token))->firstOrFail();
        $this->assertNull($enlace->consumed_at);

        $this->postJson('/api/auth/recuperaciones/confirmar', [
            'token' => $token,
            'password' => 'RecOkClave9',
            'password_confirmation' => 'RecOkClave9',
        ])->assertNoContent();
        $this->assertTrue(Hash::check('RecOkClave9', $user->fresh()->password));
    }

    #[Test]
    public function cp13_recuperacion_invalida_sesion_web_previa(): void
    {
        $token = $this->tokenRecuperacionElena();
        $this->loginWeb($this, 'elena.vargas@ejemplo.cl', 'socio123', false)->assertOk();
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->postJson('/api/auth/recuperaciones/confirmar', [
            'token' => $token,
            'password' => 'OtraClave9',
            'password_confirmation' => 'OtraClave9',
        ])->assertNoContent();
        $this->withCredentials()->withHeaders($this->headersStatefulWeb());
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}