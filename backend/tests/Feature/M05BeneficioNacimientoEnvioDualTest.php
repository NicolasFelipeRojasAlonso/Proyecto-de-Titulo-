<?php

namespace Tests\Feature;

use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M05NacimientoEscenario;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

/** INT-05 · RNF-03 — dos envíos simultáneos misma unidad de beneficio (SQLite aislada). */
class M05BeneficioNacimientoEnvioDualTest extends TestCase
{
    private string $sqlitePath;

    private User $socioUser;

    private Socio $socio;

    protected function setUp(): void
    {
        $this->sqlitePath = dirname(__DIR__, 2).'/database/m05_int05_'.bin2hex(random_bytes(6)).'.sqlite';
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
        Storage::fake('local');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $admin = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        M11EscenarioSynth::evidenciaActoPolitica(100);

        $this->socioUser = User::query()->where('email', 'elena.vargas@ejemplo.cl')->firstOrFail();
        $this->socioUser->forceFill(['password' => bcrypt('socio123')])->save();
        $this->socio = Socio::query()->where('user_id', $this->socioUser->id)->firstOrFail();
        $this->socio->update(['fecha_habilitacion_beneficios' => now()->subYear()->toDateString()]);
        CargaFamiliar::query()->create([
            'socio_id' => $this->socio->id,
            'nombre' => 'Hija Dual',
            'run' => '22.444.555-6',
            'estado' => 'vigente',
        ]);
        M05NacimientoEscenario::publicarReglasNacimientoSoloSiFaltan($this, $admin);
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
     * @return array{id: int, version_envio: int, regla_version_id: int, base_version_id: int}
     */
    private function prepararBorradorListo(string $suffix): array
    {
        Sanctum::actingAs($this->socioUser);
        $cargaId = (int) CargaFamiliar::query()->where('socio_id', $this->socio->id)->value('id');
        $borrador = $this->postJson('/api/socio/beneficios/solicitudes', ['beneficio_codigo' => 'NACIMIENTO'])->json('data');
        $rev = $this->patchJson("/api/socio/beneficios/solicitudes/{$borrador['id']}", [
            'version_esperada' => 1,
            'fecha_evento' => '2026-08-01',
            'carga_id' => $cargaId,
        ])->json('data.revision');
        $this->postJson("/api/socio/beneficios/solicitudes/{$borrador['id']}/documentos", [
            'proposito' => 'certificado_nacimiento',
            'archivo' => UploadedFile::fake()->create('cert-'.$suffix.'.pdf', 10, 'application/pdf'),
        ]);
        $prev = $this->postJson("/api/socio/beneficios/solicitudes/{$borrador['id']}/previsualizar")->json('data');

        return [
            'id' => (int) $borrador['id'],
            'version_envio' => $rev + 1,
            'regla_version_id' => (int) $prev['regla_version_id'],
            'base_version_id' => (int) $prev['base_version_id'],
        ];
    }

    #[Test]
    public function int_05_dos_envios_simultaneos_una_reserva_activa(): void
    {
        $a = $this->prepararBorradorListo('a');
        $b = $this->prepararBorradorListo('b');
        $barrierDir = sys_get_temp_dir().'/m05_int05_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $out1 = tempnam(sys_get_temp_dir(), 'm05e1');
        $out2 = tempnam(sys_get_temp_dir(), 'm05e2');
        $db = $this->sqlitePath;
        $mk = static fn (string $wid, string $out, int $solId, string $idem) => [
            PHP_BINARY,
            base_path('tests/Feature/Support/m05_envio_worker.php'),
            $db,
            $out,
            (string) $solId,
            $wid === 'w1' ? (string) $a['version_envio'] : (string) $b['version_envio'],
            (string) ($wid === 'w1' ? $a['regla_version_id'] : $b['regla_version_id']),
            (string) ($wid === 'w1' ? $a['base_version_id'] : $b['base_version_id']),
            'elena.vargas@ejemplo.cl',
            'socio123',
            $idem,
        ];
        $envBase = [
            'M05_ENVIO_BARRIER_DIR' => $barrierDir,
            'M05_ENVIO_BARRIER_SEG' => '45',
        ];

        $this->liberarSqlite();
        $p1 = proc_open($mk('w1', $out1, $a['id'], 'int05-a'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1, base_path(), $envBase + ['M05_ENVIO_WORKER' => 'w1']);
        $p2 = proc_open($mk('w2', $out2, $b['id'], 'int05-b'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2, base_path(), $envBase + ['M05_ENVIO_WORKER' => 'w2']);
        proc_close($p1);
        proc_close($p2);
        $this->reconectarSqlite();

        $r1 = json_decode((string) file_get_contents($out1), true, 512, JSON_THROW_ON_ERROR);
        $r2 = json_decode((string) file_get_contents($out2), true, 512, JSON_THROW_ON_ERROR);
        @unlink($out1);
        @unlink($out2);

        $ok = ($r1['status'] === 200 ? 1 : 0) + ($r2['status'] === 200 ? 1 : 0);
        $dup = ($r1['status'] === 409 ? 1 : 0) + ($r2['status'] === 409 ? 1 : 0);
        $this->assertSame(1, $ok, json_encode(['w1' => $r1, 'w2' => $r2], JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, $dup, json_encode(['w1' => $r1, 'w2' => $r2], JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, DB::table('beneficios_otorgamiento_reservas')->count());
        $this->assertSame(1, DB::table('beneficios_solicitudes')->where('estado', 'PENDIENTE')->count());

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