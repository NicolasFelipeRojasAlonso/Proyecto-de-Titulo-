<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\M01\M01CorreoSimService;
use App\Services\M01\M01EnlaceAccesoService;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Support\M01SesionWebTestkit;
use Tests\TestCase;

class M01CarreraSesionCpTest extends TestCase
{
    use M01SesionWebTestkit;
    use RefreshDatabase;

    private string $sqliteCarrera;

    protected function setUp(): void
    {
        $this->sqliteCarrera = dirname(__DIR__, 2).'/database/m01_carrera_cp_'.bin2hex(random_bytes(6)).'.sqlite';
        if (is_file($this->sqliteCarrera)) {
            unlink($this->sqliteCarrera);
        }
        touch($this->sqliteCarrera);
        putenv('DB_DATABASE='.$this->sqliteCarrera);
        $_ENV['DB_DATABASE'] = $this->sqliteCarrera;
        parent::setUp();
        Config::set('database.connections.sqlite.database', $this->sqliteCarrera);
        DB::purge('sqlite');
        $this->artisan('migrate:fresh', ['--force' => true]);
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
        Config::set('bienestar.m01.correo_sim_guardar_sello', true);
        Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
        Config::set('bienestar.m01.recuperacion_procesar_inline', true);
        Config::set('bienestar.m01.sesion_web_habilitada', true);
        Config::set('bienestar.m01.concurrencia_barrier_segundos', 45);
        $this->seed(DemoBienestarSeeder::class);
        User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail()
            ->forceFill(['email_verified_at' => now('UTC'), 'm01_estado_cuenta' => 'activa'])->save();
    }

    protected function tearDown(): void
    {
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_DATABASE'] = ':memory:';
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        if (isset($this->sqliteCarrera) && is_file($this->sqliteCarrera)) {
            unlink($this->sqliteCarrera);
        }
        parent::tearDown();
    }

    private function liberarSqliteParaWorkers(): void
    {
        DB::disconnect('sqlite');
    }

    private function reconectarSqliteTrasWorkers(): void
    {
        Config::set('database.connections.sqlite.database', $this->sqliteCarrera);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
    }

    private function tokenRecuperacion(): string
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
    public function cp14_carrera_login_y_recuperacion_revoca_sesion_y_token(): void
    {
        $token = $this->tokenRecuperacion();
        $userAntes = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $versionAntes = (int) $userAntes->m01_auth_version;

        $barrierDir = sys_get_temp_dir().'/m01_barrier_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $outLogin = tempnam(sys_get_temp_dir(), 'm01login');
        $outConfirm = tempnam(sys_get_temp_dir(), 'm01conf');

        try {
            $this->liberarSqliteParaWorkers();
            $procLogin = proc_open([
                PHP_BINARY,
                base_path('tests/Feature/Support/m01_carrera_worker.php'),
                'login',
                $this->sqliteCarrera,
                $outLogin,
                'elena.vargas@ejemplo.cl',
                'socio123',
            ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipesL, base_path(), [
                'M01_CONCURRENCIA_BARRIER_DIR' => $barrierDir,
                'M01_CONCURRENCIA_WORKER' => 'w1',
                'M01_CONCURRENCIA_TRACE' => '1',
            ]);
            $procConfirm = proc_open([
                PHP_BINARY,
                base_path('tests/Feature/Support/m01_carrera_worker.php'),
                'confirm',
                $this->sqliteCarrera,
                $outConfirm,
                $token,
                'CarreraNueva9',
            ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipesC, base_path(), [
                'M01_CONCURRENCIA_BARRIER_DIR' => $barrierDir,
                'M01_CONCURRENCIA_WORKER' => 'w2',
                'M01_CONCURRENCIA_TRACE' => '1',
                'M01_BARRIER_SEG' => '45',
            ]);
            proc_close($procLogin);
            proc_close($procConfirm);
            $this->reconectarSqliteTrasWorkers();
        } finally {
            array_map(static fn (string $f) => @unlink($f), glob($barrierDir.'/*') ?: []);
            @rmdir($barrierDir);
        }

        $loginBody = json_decode((string) file_get_contents($outLogin), true, 512, JSON_THROW_ON_ERROR);
        $confirmBody = json_decode((string) file_get_contents($outConfirm), true, 512, JSON_THROW_ON_ERROR);
        @unlink($outLogin);
        @unlink($outConfirm);

        $this->assertSame(204, $confirmBody['status'], 'confirmar: '.json_encode($confirmBody, JSON_UNESCAPED_UNICODE));
        $bearer = (string) ($loginBody['body']['token'] ?? '');
        if ($bearer !== '' && $loginBody['status'] === 200) {
            $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$bearer])->assertUnauthorized();
        }

        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->assertGreaterThan($versionAntes, (int) $user->m01_auth_version);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());
        $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'socio123',
            'emitir_bearer' => true,
        ])->assertStatus(422);
        $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => 'CarreraNueva9',
            'emitir_bearer' => true,
        ])->assertOk();

        if (Schema::hasTable('m01_concurrencia_traza')) {
            $traza = DB::table('m01_concurrencia_traza')->whereIn('fase', [
                'antes_lock_usuario',
                'antes_commit_revocacion',
                'login_sincronizado',
            ])->count();
            $workers = DB::table('m01_concurrencia_traza')->distinct()->pluck('worker')->count();
            if ($traza < 2 || $workers < 2) {
                $this->markTestSkipped('CP14: solapamiento no acreditado en SQLite (pendiente motor institucional).');
            }
        }
    }

    #[Test]
    public function cp12_dos_confirmaciones_con_barrera_un_solo_exito(): void
    {
        if (! Schema::hasTable('m01_concurrencia_traza')) {
            $this->markTestSkipped('CP12: sin tabla de traza M01.');
        }

        DB::table('m01_concurrencia_traza')->truncate();
        $token = $this->tokenRecuperacion();
        $barrierDir = sys_get_temp_dir().'/m01_barrier_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $out1 = tempnam(sys_get_temp_dir(), 'm01a');
        $out2 = tempnam(sys_get_temp_dir(), 'm01b');

        $db = $this->sqliteCarrera;
        $mk = static function (string $wid, string $out) use ($token, $barrierDir, $db): array {
            return [
                PHP_BINARY,
                base_path('tests/Feature/Support/m01_carrera_worker.php'),
                'confirm',
                $db,
                $out,
                $token,
                $wid === 'w1' ? 'NuevaClave9a' : 'NuevaClave9b',
            ];
        };

        $workerEnv = static fn (string $wid): array => [
            'M01_CONCURRENCIA_BARRIER_DIR' => $barrierDir,
            'M01_CONCURRENCIA_WORKER' => $wid,
            'M01_CONCURRENCIA_TRACE' => '1',
            'M01_BARRIER_SEG' => '45',
            'M01_CP12_DUAL_CONFIRM' => '1',
        ];

        $this->liberarSqliteParaWorkers();
        $p1 = proc_open($mk('w1', $out1), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1, base_path(), $workerEnv('w1'));
        $p2 = proc_open($mk('w2', $out2), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2, base_path(), $workerEnv('w2'));
        $c1 = proc_close($p1);
        $c2 = proc_close($p2);
        $this->reconectarSqliteTrasWorkers();

        $b1 = json_decode((string) file_get_contents($out1), true, 512, JSON_THROW_ON_ERROR);
        $b2 = json_decode((string) file_get_contents($out2), true, 512, JSON_THROW_ON_ERROR);
        @unlink($out1);
        @unlink($out2);

        $exitos = ($b1['status'] === 204 ? 1 : 0) + ($b2['status'] === 204 ? 1 : 0);
        $resumenWorkers = sprintf(
            'w1: status=%s exit=%s fase=%s error=%s body=%s | w2: status=%s exit=%s fase=%s error=%s body=%s',
            (string) ($b1['status'] ?? '?'),
            (string) $c1,
            (string) ($b1['ultima_fase'] ?? '—'),
            (string) ($b1['error'] ?? '—'),
            json_encode($b1['body'] ?? null, JSON_UNESCAPED_UNICODE),
            (string) ($b2['status'] ?? '?'),
            (string) $c2,
            (string) ($b2['ultima_fase'] ?? '—'),
            (string) ($b2['error'] ?? '—'),
            json_encode($b2['body'] ?? null, JSON_UNESCAPED_UNICODE),
        );

        $this->assertSame(
            1,
            $exitos,
            'CP12 funcional: debe existir exactamente una confirmación 204. '.$resumenWorkers,
        );

        $user = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $claveGanadora = $b1['status'] === 204 ? 'NuevaClave9a' : 'NuevaClave9b';
        $clavePerdedora = $b1['status'] === 204 ? 'NuevaClave9b' : 'NuevaClave9a';
        $this->assertTrue(Hash::check($claveGanadora, (string) $user->password), 'CP12: la contraseña vigente debe ser la del worker exitoso.');
        $this->postJson('/api/auth/login', [
            'email' => 'elena.vargas@ejemplo.cl',
            'password' => $clavePerdedora,
            'emitir_bearer' => true,
        ])->assertStatus(422);

        $trazaArchivo = static function (string $fase) use ($barrierDir): array {
            $workers = [];
            foreach (['w1', 'w2'] as $wid) {
                if (is_file($barrierDir.'/traza_'.$wid.'_'.$fase)) {
                    $workers[] = $wid;
                }
            }

            return $workers;
        };

        $workersPrehttp = $trazaArchivo('confirm_prehttp');
        $workersEnLock = $trazaArchivo('antes_lock_usuario');
        $trazaDb = DB::table('m01_concurrencia_traza')->orderBy('microtime_us')->get();

        $this->assertCount(
            2,
            $workersPrehttp,
            'CP12 verificación: ambos workers deben alcanzar confirm_prehttp. Archivo barrera + DB: '.$trazaDb->toJson(),
        );
        $this->assertCount(
            2,
            $workersEnLock,
            'CP12 verificación: solapamiento en antes_lock_usuario (archivo barrera; la fila DB del worker que pierde puede revertirse). DB: '.$trazaDb->toJson(),
        );

        array_map(static fn (string $f) => @unlink($f), glob($barrierDir.'/*') ?: []);
        @rmdir($barrierDir);
    }
}