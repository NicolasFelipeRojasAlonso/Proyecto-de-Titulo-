<?php

namespace Tests\Feature;

use App\Models\M01EnlaceAcceso;
use App\Models\M01RecuperacionPendiente;
use App\Models\User;
use App\Services\M01\M01LimitesAccesoService;
use Carbon\Carbon;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class M01LimitesCompartidosCpTest extends TestCase
{
    private string $sqlite;

    protected function setUp(): void
    {
        $this->sqlite = dirname(__DIR__, 2).'/database/m01_limites_cp.sqlite';
        if (file_exists($this->sqlite)) {
            unlink($this->sqlite);
        }
        touch($this->sqlite);

        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->sqlite);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->artisan('migrate:fresh', ['--force' => true]);
        $this->seed(DemoBienestarSeeder::class);
        User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()
            ->forceFill(['email_verified_at' => now('UTC'), 'm01_estado_cuenta' => 'activa'])->save();
        Config::set('bienestar.m01.recuperacion_procesar_inline', true);
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
    }

    #[Test]
    public function cp18_dos_instancias_comparten_cuota_login_par(): void
    {
        $email = 'elena.vargas@ejemplo.cl';
        $ip = '198.51.100.77';
        foreach (['instancia-a', 'instancia-b', 'instancia-a'] as $marca) {
            $this->withHeader('X-M01-Instancia-Prueba', $marca)
                ->postJson('/api/auth/login', [
                    'email' => $email,
                    'password' => 'incorrecta',
                    'sesion_web' => false,
                ], ['REMOTE_ADDR' => $ip])
                ->assertStatus(422);
        }
        foreach (['instancia-b', 'instancia-a'] as $marca) {
            $this->withHeader('X-M01-Instancia-Prueba', $marca)
                ->postJson('/api/auth/login', [
                    'email' => $email,
                    'password' => 'incorrecta',
                    'sesion_web' => false,
                ], ['REMOTE_ADDR' => $ip])
                ->assertStatus(422);
        }

        $cmd = sprintf(
            'php %s %s %s %s %d',
            escapeshellarg(base_path('tests/Feature/Support/m01_limites_worker.php')),
            escapeshellarg($this->sqlite),
            escapeshellarg($email),
            escapeshellarg($ip),
            1,
        );
        $json = shell_exec($cmd);
        if (is_string($json) && $json !== '') {
            $worker = json_decode(trim($json), true);
            $this->assertTrue(((int) ($worker['fallos'] ?? 0)) + ((int) ($worker['bloqueados'] ?? 0)) >= 1);
        }

        $fila = DB::table('m01_limite_contadores')->where('clave', 'like', '%LOGIN_PAR%')->first();
        $this->assertNotNull($fila);
        $this->assertGreaterThanOrEqual(5, (int) $fila->conteo);
        $this->withHeader('X-M01-Instancia-Prueba', 'instancia-b')
            ->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'incorrecta',
                'sesion_web' => false,
            ], ['REMOTE_ADDR' => $ip])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Demasiados intentos. Intente nuevamente más tarde.');
    }

    #[Test]
    public function cp18_reapertura_tras_15_minutos(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-03T10:00:00Z'));
        $email = 'elena.vargas@ejemplo.cl';
        $ip = '198.51.100.88';
        for ($i = 0; $i < 5; $i++) {
            $this->withHeader('X-M01-Reloj-Prueba', '2026-12-03T10:00:00Z')
                ->postJson('/api/auth/login', [
                    'email' => $email,
                    'password' => 'mala',
                    'sesion_web' => false,
                ], ['REMOTE_ADDR' => $ip])
                ->assertStatus(422);
        }

        $this->withHeader('X-M01-Reloj-Prueba', '2026-12-03T10:00:00Z')
            ->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'mala',
                'sesion_web' => false,
            ], ['REMOTE_ADDR' => $ip])
            ->assertStatus(422);

        $this->withHeader('X-M01-Reloj-Prueba', '2026-12-03T10:16:00Z')
            ->postJson('/api/auth/login', [
                'email' => $email,
                'password' => 'socio123',
                'sesion_web' => false,
            ], ['REMOTE_ADDR' => $ip])
            ->assertOk();
        Carbon::setTestNow();
    }

    #[Test]
    public function cp18_recuperacion_ip_compartida_entre_instancias(): void
    {
        $ip = '198.51.100.99';
        for ($i = 0; $i < 15; $i++) {
            $instancia = $i % 2 === 0 ? 'A' : 'B';
            $this->postJson('/api/auth/recuperaciones', [
                'email' => "socio{$instancia}{$i}@ejemplo.cl",
            ], ['REMOTE_ADDR' => $ip])->assertStatus(202);
        }
        $enlacesAntes = M01EnlaceAcceso::query()->where('proposito', 'RECUPERACION')->count();
        $pendientesAntes = M01RecuperacionPendiente::query()->count();
        $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'], ['REMOTE_ADDR' => $ip])
            ->assertStatus(202);
        $enlacesDespues = M01EnlaceAcceso::query()->where('proposito', 'RECUPERACION')->count();
        $this->assertSame($enlacesAntes, $enlacesDespues);
        $this->assertSame($pendientesAntes, M01RecuperacionPendiente::query()->count());
    }

    #[Test]
    public function cp18_limitador_indisponible_bloquea_sin_enlaces_ni_credenciales(): void
    {
        Config::set('bienestar.m01.limitador_forzar_indisponible', true);
        $enlaces = M01EnlaceAcceso::query()->count();
        $hashAntes = User::query()->where('email', 'elena.vargas@ejemplo.cl')->value('password');

        $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
        ])->assertStatus(503);
        $this->postJson('/api/auth/recuperaciones', ['email' => 'elena.vargas@ejemplo.cl'])->assertStatus(503);

        $this->assertSame($enlaces, M01EnlaceAcceso::query()->count());
        $this->assertSame($hashAntes, User::query()->where('email', 'elena.vargas@ejemplo.cl')->value('password'));
    }

    #[Test]
    public function cp18_restantes_consulta_por_operacion(): void
    {
        $lim = app(M01LimitesAccesoService::class);
        $ip = '203.0.113.5';
        $ventana = 900;
        for ($i = 0; $i < 3; $i++) {
            $lim->intentar(M01LimitesAccesoService::OP_LOGIN_IP, $ip, 30, $ventana);
        }
        $estado = $lim->estado(M01LimitesAccesoService::OP_LOGIN_IP, $ip, 30, $ventana);
        $this->assertSame(27, $estado['restantes']);
    }
}