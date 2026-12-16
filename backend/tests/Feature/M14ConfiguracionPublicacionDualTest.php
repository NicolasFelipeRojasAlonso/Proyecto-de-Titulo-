<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M14ConfiguracionPublicacionDualTest extends TestCase
{
    private string $sqlitePath;

    protected function setUp(): void
    {
        $this->sqlitePath = dirname(__DIR__, 2).'/database/m14_cfg08_dual_'.bin2hex(random_bytes(6)).'.sqlite';
        if (is_file($this->sqlitePath)) {
            unlink($this->sqlitePath);
        }
        touch($this->sqlitePath);
        putenv('DB_DATABASE='.$this->sqlitePath);
        $_ENV['DB_DATABASE'] = $this->sqlitePath;
        parent::setUp();
        Config::set('database.connections.sqlite.database', $this->sqlitePath);
        DB::purge('sqlite');
        $this->artisan('migrate:fresh', ['--force' => true]);
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $admin->forceFill(['password' => bcrypt('directorio123')])->save();
    }

    protected function tearDown(): void
    {
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_DATABASE'] = ':memory:';
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        if (isset($this->sqlitePath) && is_file($this->sqlitePath)) {
            unlink($this->sqlitePath);
        }
        parent::tearDown();
    }

    /**
     * @return array{navidad_id: int, version_id: int}
     */
    private function prepararNavidadBorrador(): array
    {
        $admin = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
        Sanctum::actingAs($admin);
        $baseId = $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'GRADO_15',
            'clase' => 'BASE',
            'esquema_codigo' => 'BASE_GRADO',
        ])->json('data.regla_id');
        $vb = $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones")->json('data');
        $this->postJson("/api/directorio/configuracion/reglas/{$baseId}/versiones/{$vb['version_id']}/publicar", [
            'revision_esperada' => 1,
            'revision_agenda_esperada' => 0,
            'fecha_desde' => '2026-01-01',
            'fuente_ref' => 'DEMO-CFG-12',
            'motivo' => 'Base',
            'evidencia_id' => 100,
        ], ['Idempotency-Key' => 'dual-base'])->assertCreated();
        M11EscenarioSynth::evidenciaActoPolitica(100);

        $navId = (int) $this->postJson('/api/directorio/configuracion/reglas', [
            'codigo' => 'NAVIDAD',
            'clase' => 'BENEFICIO',
            'esquema_codigo' => 'BENEFICIO_LOTE',
        ])->json('data.regla_id');
        $vn = $this->postJson("/api/directorio/configuracion/reglas/{$navId}/versiones")->json('data');

        return ['navidad_id' => $navId, 'version_id' => (int) $vn['version_id']];
    }

    #[Test]
    public function cfg_08_concurrente_mismo_dia_un_solo_hito(): void
    {
        $ctx = $this->prepararNavidadBorrador();
        $fecha = '2029-05-15';
        $barrierDir = sys_get_temp_dir().'/m14_cfg08_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $out1 = tempnam(sys_get_temp_dir(), 'm14p1');
        $out2 = tempnam(sys_get_temp_dir(), 'm14p2');
        $db = $this->sqlitePath;
        $worker = static fn (string $wid, string $out, string $idem) => [
            PHP_BINARY,
            base_path('tests/Feature/Support/m14_publicar_worker.php'),
            $db,
            $out,
            (string) $ctx['navidad_id'],
            (string) $ctx['version_id'],
            $fecha,
            $idem,
            'directorio@peralillo.demo',
            'directorio123',
            $wid,
        ];
        $env = [
            'M14_CFG08_BARRIER_DIR' => $barrierDir,
            'M14_CFG08_BARRIER_SEG' => '45',
        ];

        $this->liberarSqlite();
        $p1 = proc_open($worker('w1', $out1, 'cfg08-dual-w1'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1, base_path(), $env + ['M14_CFG08_WORKER' => 'w1']);
        $p2 = proc_open($worker('w2', $out2, 'cfg08-dual-w2'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2, base_path(), $env + ['M14_CFG08_WORKER' => 'w2']);
        proc_close($p1);
        proc_close($p2);
        $this->reconectarSqlite();

        $j1 = json_decode((string) file_get_contents($out1), true, 512, JSON_THROW_ON_ERROR);
        $j2 = json_decode((string) file_get_contents($out2), true, 512, JSON_THROW_ON_ERROR);
        @unlink($out1);
        @unlink($out2);

        $statuses = [$j1['status'], $j2['status']];
        sort($statuses);
        $this->assertSame([201, 409], $statuses, 'CFG-08: ganador 201 y perdedor 409. '.json_encode([$j1, $j2]));
        foreach ([$j1, $j2] as $j) {
            if ((int) $j['status'] === 409) {
                $codigo = $j['body']['code'] ?? $j['body']['codigo'] ?? null;
                $this->assertContains($codigo, ['VERSION_INMUTABLE', 'FECHA_OCUPADA'], json_encode($j['body']));
            }
        }
        $this->assertNotContains(500, $statuses);

        $hitos = DB::table('configuracion_programaciones')
            ->where('regla_id', $ctx['navidad_id'])
            ->where('fecha_desde', $fecha)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->count();
        $this->assertSame(1, $hitos);

        foreach (['w1', 'w2'] as $wid) {
            $this->assertFileExists($barrierDir.'/bootstrap_'.$wid);
            $this->assertFileExists($barrierDir.'/traza_'.$wid.'_prehttp');
            $this->assertFileExists($barrierDir.'/traza_'.$wid.'_antes_lock', 'CFG-08: solapamiento antes del lock');
        }
        array_map(static fn (string $f) => @unlink($f), glob($barrierDir.'/*') ?: []);
        @rmdir($barrierDir);
    }

    #[Test]
    public function cfg_08_concurrente_misma_idempotencia_rejuega_resultado(): void
    {
        $ctx = $this->prepararNavidadBorrador();
        $fecha = '2029-06-20';
        $idem = 'cfg08-idem-compartida';
        $barrierDir = sys_get_temp_dir().'/m14_cfg08_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $out1 = tempnam(sys_get_temp_dir(), 'm14p1');
        $out2 = tempnam(sys_get_temp_dir(), 'm14p2');
        $db = $this->sqlitePath;
        $worker = static fn (string $wid, string $out) => [
            PHP_BINARY,
            base_path('tests/Feature/Support/m14_publicar_worker.php'),
            $db,
            $out,
            (string) $ctx['navidad_id'],
            (string) $ctx['version_id'],
            $fecha,
            $idem,
            'directorio@peralillo.demo',
            'directorio123',
            $wid,
        ];
        $env = [
            'M14_CFG08_BARRIER_DIR' => $barrierDir,
            'M14_CFG08_BARRIER_SEG' => '45',
            'M14_CFG08_MOTIVO' => 'CFG-08 concurrente idem compartida',
        ];

        $this->liberarSqlite();
        $p1 = proc_open($worker('w1', $out1), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1, base_path(), $env);
        $p2 = proc_open($worker('w2', $out2), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2, base_path(), $env);
        proc_close($p1);
        proc_close($p2);
        $this->reconectarSqlite();

        $j1 = json_decode((string) file_get_contents($out1), true, 512, JSON_THROW_ON_ERROR);
        $j2 = json_decode((string) file_get_contents($out2), true, 512, JSON_THROW_ON_ERROR);
        @unlink($out1);
        @unlink($out2);

        $this->assertSame(201, $j1['status']);
        $this->assertSame(201, $j2['status']);
        $this->assertSame($j1['body'], $j2['body']);
        $hitos = DB::table('configuracion_programaciones')
            ->where('regla_id', $ctx['navidad_id'])
            ->where('fecha_desde', $fecha)
            ->where('tipo', 'ACTIVAR')
            ->whereNull('cancelada_at')
            ->count();
        $this->assertSame(1, $hitos);
        array_map(static fn (string $f) => @unlink($f), glob($barrierDir.'/*') ?: []);
        @rmdir($barrierDir);
    }

    private function liberarSqlite(): void
    {
        DB::disconnect('sqlite');
    }

    private function reconectarSqlite(): void
    {
        Config::set('database.connections.sqlite.database', $this->sqlitePath);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
    }
}