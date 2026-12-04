<?php

declare(strict_types=1);

/**
 * Valida snapshots pre-reconfirmación y ejecuta confirmar tras reverso (CON-09).
 * Usa la misma SQLite E2E que prepare_e2e_historial_con09.php.
 */
$root = dirname(__DIR__);
$sqlite = $root.'/database/aportes_e2e_historial.sqlite';
$metaPath = $root.'/database/.e2e_historial_meta.json';

if (! is_file($sqlite) || ! is_file($metaPath)) {
    fwrite(STDERR, "Ejecute prepare_e2e_historial_con09.php primero.\n");
    exit(1);
}

/** @var array<string, mixed> $meta */
$meta = json_decode((string) file_get_contents($metaPath), true, 512, JSON_THROW_ON_ERROR);

require $root.'/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$_ENV['DB_DATABASE'] = $sqlite;
$_SERVER['DB_DATABASE'] = $sqlite;
putenv('DB_DATABASE='.$sqlite);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder::useApplication($app);

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

use App\Enums\EstadoConciliacionAporte;
use App\Enums\EstadoIndividualConciliacion;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
$runner = new class ('verify_reconfirm') extends Tests\TestCase {
    public function bootHttp(): void
    {
        parent::setUp();
    }
};
$runner->bootHttp();

$directorio = User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
Sanctum::actingAs($directorio);

$periodo = '2026-09';
$vReg = (int) $meta['version_regularizada'];
$vRev = (int) $meta['v_reverso'];
$socS02 = (int) $meta['soc_s02'];
$socS03 = (int) $meta['soc_s03'];

$antesReg = $runner->getJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/{$vReg}")
    ->assertOk()
    ->json('data');
if ($antesReg['estado'] !== EstadoConciliacionAporte::Regularizada->value || $antesReg['total_directos_clp'] !== 33_000) {
    fwrite(STDERR, "Snapshot REGULARIZADA inesperado.\n");
    exit(1);
}

$pendiente = $runner->getJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/{$vRev}")
    ->assertOk()
    ->json('data');
if ($pendiente['total_directos_clp'] !== 32_000 || $pendiente['evaluacion_individual'] !== 'pendiente') {
    fwrite(STDERR, "Versión PENDIENTE post-reverso inesperada.\n");
    exit(1);
}

$prev = $runner->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/previsualizar", [
    'version_esperada' => $vRev,
])->assertOk();
$s02Prev = collect($prev->json('data.socios'))->firstWhere('socio_id', $socS02);
if (($s02Prev['brecha_clp'] ?? null) !== -1_000) {
    fwrite(STDERR, "Brecha S-02 en previsualizar distinta de -1000.\n");
    exit(1);
}

$runner->postJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/confirmar", [
    'version_esperada' => $vRev,
    'huella' => $prev->json('data.huella'),
], ['Idempotency-Key' => 'e2e-hist-reconf'])->assertCreated();

$vNueva = (int) $runner->getJson("/api/directorio/aportes/periodos/{$periodo}")
    ->json('data.periodo_version_vigente');

$nueva = $runner->getJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/{$vNueva}")
    ->assertOk()
    ->json('data');
$s02 = collect($nueva['socios'])->firstWhere('socio_id', $socS02);
$s03 = collect($nueva['socios'])->firstWhere('socio_id', $socS03);
if (($s02['brecha_clp'] ?? null) !== -1_000) {
    fwrite(STDERR, "S-02 brecha tras reconfirmar: ".json_encode($s02)."\n");
    exit(1);
}
if (($s03['estado'] ?? null) !== EstadoIndividualConciliacion::AlDia->value) {
    fwrite(STDERR, "S-03 no al día tras reconfirmar.\n");
    exit(1);
}

$despuesReg = $runner->getJson("/api/directorio/aportes/periodos/{$periodo}/conciliaciones/{$vReg}")
    ->assertOk()
    ->json('data');
if ($despuesReg['total_directos_clp'] !== 33_000
    || $despuesReg['estado'] !== EstadoConciliacionAporte::Regularizada->value) {
    fwrite(STDERR, "Snapshot REGULARIZADA alterado tras reconfirmación.\n");
    exit(1);
}

echo "E2E_HISTORIAL_RECONFIRM_OK\n";
echo "version_nueva={$vNueva} brecha_s02=-1000 s03=".EstadoIndividualConciliacion::AlDia->value."\n";