<?php

namespace Tests\Feature;

use App\Enums\EstadoIncorporacion;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Database\Seeders\M11CatalogoSeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

class M02IncorporacionInc10DualTest extends TestCase
{
    private string $sqliteInc10;

    protected function setUp(): void
    {
        $this->sqliteInc10 = dirname(__DIR__, 2).'/database/m02_inc10_dual_'.bin2hex(random_bytes(6)).'.sqlite';
        if (is_file($this->sqliteInc10)) {
            unlink($this->sqliteInc10);
        }
        touch($this->sqliteInc10);
        putenv('DB_DATABASE='.$this->sqliteInc10);
        $_ENV['DB_DATABASE'] = $this->sqliteInc10;
        parent::setUp();
        Config::set('database.connections.sqlite.database', $this->sqliteInc10);
        DB::purge('sqlite');
        $this->artisan('migrate:fresh', ['--force' => true]);
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
        $this->seed(M11CatalogoSeeder::class);
        $this->seed(DemoBienestarSeeder::class);
        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        $dirA = M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
        $dirA->forceFill(['password' => bcrypt('directorio123')])->save();
        $dirB = M11EscenarioSynth::ocuparCupo(2, 'directorio2@peralillo.demo', 'ADMIN_COMITE')['user'];
        $dirB->forceFill(['password' => bcrypt('directorio123')])->save();
    }

    protected function tearDown(): void
    {
        putenv('DB_DATABASE=:memory:');
        $_ENV['DB_DATABASE'] = ':memory:';
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        if (isset($this->sqliteInc10) && is_file($this->sqliteInc10)) {
            unlink($this->sqliteInc10);
        }
        parent::tearDown();
    }

    #[Test]
    public function inc10_dos_procesos_solapamiento_y_una_sola_resolucion(): void
    {
        $postulante = User::query()->where('email', 'pedro.postulante@ejemplo.cl')->firstOrFail();
        Sanctum::actingAs($postulante);
        $folio = $this->postJson('/api/socio/incorporacion', [
            'nombre' => 'Pedro Lagos Muñoz',
            'run' => '12.345.678-5',
            'grado' => 'Administrativo grado 12',
            'calidad_contractual' => 'planta',
            'acepta_descuento_4' => true,
            'cargas' => [['nombre' => 'Ana Dual', 'run' => '18.765.432-7']],
        ], ['Idempotency-Key' => 'inc10-dual-base'])->assertCreated()->json('data.id');

        $barrierDir = sys_get_temp_dir().'/m02_inc10_'.bin2hex(random_bytes(4));
        mkdir($barrierDir);
        $outApr = tempnam(sys_get_temp_dir(), 'm02apr');
        $outRech = tempnam(sys_get_temp_dir(), 'm02rej');
        $db = $this->sqliteInc10;
        $mk = static fn (string $modo, string $wid, string $out, string $email) => [
            PHP_BINARY,
            base_path('tests/Feature/Support/m02_inc10_worker.php'),
            $modo,
            $db,
            $out,
            $folio,
            $email,
            'directorio123',
            $wid === 'w1' ? 'inc10-dual-apr' : 'inc10-dual-rech',
        ];
        $envBase = [
            'M02_INC10_BARRIER_DIR' => $barrierDir,
            'M02_INC10_BARRIER_SEG' => '45',
        ];

        $this->liberarSqlite();
        $p1 = proc_open($mk('approve', 'w1', $outApr, 'directorio@peralillo.demo'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1, base_path(), $envBase + ['M02_INC10_WORKER' => 'w1']);
        $p2 = proc_open($mk('reject', 'w2', $outRech, 'directorio2@peralillo.demo'), [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2, base_path(), $envBase + ['M02_INC10_WORKER' => 'w2']);
        proc_close($p1);
        proc_close($p2);
        $this->reconectarSqlite();

        $apr = json_decode((string) file_get_contents($outApr), true, 512, JSON_THROW_ON_ERROR);
        $rech = json_decode((string) file_get_contents($outRech), true, 512, JSON_THROW_ON_ERROR);
        @unlink($outApr);
        @unlink($outRech);

        $ok = ($apr['status'] >= 200 && $apr['status'] < 300 ? 1 : 0)
            + ($rech['status'] >= 200 && $rech['status'] < 300 ? 1 : 0);
        $conflict = ($apr['status'] === 422 ? 1 : 0) + ($rech['status'] === 422 ? 1 : 0);
        $resumen = sprintf(
            'apr=%s worker=%s body=%s | rech=%s worker=%s body=%s',
            (string) $apr['status'],
            (string) ($apr['worker'] ?? '?'),
            json_encode($apr['body'] ?? null, JSON_UNESCAPED_UNICODE),
            (string) $rech['status'],
            (string) ($rech['worker'] ?? '?'),
            json_encode($rech['body'] ?? null, JSON_UNESCAPED_UNICODE),
        );
        $this->assertSame(1, $ok, 'INC-10 funcional: una sola resolución 2xx. '.$resumen);
        $this->assertSame(1, $conflict, 'INC-10 funcional: la otra petición debe ser 422. '.$resumen);

        $estado = SolicitudIncorporacion::query()->where('folio', $folio)->value('estado');
        $this->assertContains($estado, [EstadoIncorporacion::Aprobada, EstadoIncorporacion::Rechazada]);
        $this->assertSame(1, Socio::query()->where('user_id', $postulante->id)->count() + (int) ($estado === EstadoIncorporacion::Rechazada));
        if ($estado === EstadoIncorporacion::Aprobada) {
            $this->assertSame(1, CargaFamiliar::query()->count());
        } else {
            $this->assertSame(0, CargaFamiliar::query()->count());
        }
        $this->assertSame(1, DB::table('incorporacion_historial')->whereIn('accion', ['aprobada', 'rechazada'])->count());

        foreach (['w1', 'w2'] as $wid) {
            $this->assertFileExists($barrierDir.'/traza_'.$wid.'_confirm_prehttp', 'Verificación: worker '.$wid.' debe alcanzar pre-HTTP');
            $this->assertFileExists($barrierDir.'/traza_'.$wid.'_antes_lock', 'Verificación: solapamiento en lock '.$wid);
        }
        array_map(static fn (string $f) => @unlink($f), glob($barrierDir.'/*') ?: []);
        @rmdir($barrierDir);
    }

    private function liberarSqlite(): void
    {
        DB::disconnect('sqlite');
    }

    private function reconectarSqlite(): void
    {
        Config::set('database.connections.sqlite.database', $this->sqliteInc10);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::connection('sqlite')->statement('PRAGMA journal_mode=WAL');
        DB::connection('sqlite')->statement('PRAGMA busy_timeout=30000');
    }
}