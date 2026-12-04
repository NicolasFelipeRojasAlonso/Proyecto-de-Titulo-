<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Models\User;
use Database\Seeders\DemoBienestarSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\M11EscenarioSynth;
use Tests\TestCase;

/**
 * ACC-02 y ACC-03 sobre SQLite en archivo (dos procesos PHP).
 * Verificación equivalente en motor de despliegue (PV-13): pendiente manual.
 */
class M11CupoConcurrenciaAccTest extends TestCase
{
    private string $dbPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbPath = storage_path('framework/testing/m11_acc_'.uniqid('', true).'.sqlite');
        if (file_exists($this->dbPath)) {
            unlink($this->dbPath);
        }
        touch($this->dbPath);

        Config::set('database.connections.sqlite.database', $this->dbPath);
        Config::set('database.connections.sqlite.busy_timeout', 30_000);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->seed(DemoBienestarSeeder::class);

        $politicaId = M11EscenarioSynth::activarPoliticaVigente();
        M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
        M11EscenarioSynth::ocuparCupo(1, 'admin.acc@synth', 'ADMIN_COMITE');
    }

    protected function tearDown(): void
    {
        if (isset($this->dbPath) && file_exists($this->dbPath)) {
            @unlink($this->dbPath);
        }
        parent::tearDown();
    }

    #[Test]
    public function acc_02_dos_usuarios_ultima_plaza_una_reserva(): void
    {
        $u1 = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $u2 = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $v = M11EscenarioSynth::versionControl();

        $out1 = tempnam(sys_get_temp_dir(), 'acc1');
        $out2 = tempnam(sys_get_temp_dir(), 'acc2');
        $php = PHP_BINARY;
        $worker = base_path('scripts/m11_concurrencia_worker.php');

        $p1 = proc_open([
            $php, $worker, $this->dbPath, 'ACC-02-A', 'admin.acc@synth', 'synth-test', '7', (string) $u1->id, (string) $v, 'acc02-a', $out1,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1);
        $p2 = proc_open([
            $php, $worker, $this->dbPath, 'ACC-02-B', 'admin.acc@synth', 'synth-test', '7', (string) $u2->id, (string) $v, 'acc02-b', $out2,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2);

        $this->assertNotFalse($p1);
        $this->assertNotFalse($p2);
        proc_close($p1);
        proc_close($p2);

        [$s1] = explode("\n", (string) file_get_contents($out1), 2);
        [$s2] = explode("\n", (string) file_get_contents($out2), 2);
        $status = [(int) $s1, (int) $s2];
        sort($status);
        $this->assertSame([201, 409], $status, trim((string) file_get_contents($out1))."\n---\n".trim((string) file_get_contents($out2)));

        $this->assertSame(1, DB::table('ocupaciones_directivas')->where('cupo_numero', 7)->whereNot('estado', 'CERRADO')->count());
        @unlink($out1);
        @unlink($out2);
    }

    #[Test]
    public function acc_03_mismo_usuario_dos_plazas_una_reserva(): void
    {
        $usuario = User::factory()->create(['rol' => RolUsuario::Directorio]);
        $v = M11EscenarioSynth::versionControl();

        $out1 = tempnam(sys_get_temp_dir(), 'acc3a');
        $out2 = tempnam(sys_get_temp_dir(), 'acc3b');
        $php = PHP_BINARY;
        $worker = base_path('scripts/m11_concurrencia_worker.php');

        $p1 = proc_open([
            $php, $worker, $this->dbPath, 'ACC-03-A', 'admin.acc@synth', 'synth-test', '5', (string) $usuario->id, (string) $v, 'acc03-a', $out1,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes1);
        $p2 = proc_open([
            $php, $worker, $this->dbPath, 'ACC-03-B', 'admin.acc@synth', 'synth-test', '6', (string) $usuario->id, (string) $v, 'acc03-b', $out2,
        ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes2);

        proc_close($p1);
        proc_close($p2);

        [$s1] = explode("\n", (string) file_get_contents($out1), 2);
        [$s2] = explode("\n", (string) file_get_contents($out2), 2);
        $status = [(int) $s1, (int) $s2];
        sort($status);
        $this->assertSame([201, 409], $status, trim((string) file_get_contents($out1))."\n---\n".trim((string) file_get_contents($out2)));
        $this->assertSame(1, DB::table('ocupaciones_directivas')->where('usuario_id', $usuario->id)->whereNot('estado', 'CERRADO')->count());

        @unlink($out1);
        @unlink($out2);
    }

}