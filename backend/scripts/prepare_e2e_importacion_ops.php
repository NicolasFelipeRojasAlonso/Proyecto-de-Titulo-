<?php

declare(strict_types=1);

/**
 * SQLite para E2E descarte/sustitución: período 2026-11 con lote vigente confirmado.
 */
$root = dirname(__DIR__);
$sqlite = $root.'/database/aportes_e2e_importacion.sqlite';
if (file_exists($sqlite)) {
    unlink($sqlite);
}
touch($sqlite);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();
$_ENV['DB_DATABASE'] = $sqlite;
$_SERVER['DB_DATABASE'] = $sqlite;
putenv('DB_DATABASE='.$sqlite);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder('e2e_imp_ops');
$seeder->bootstrapForE2e();

use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\NominaXlsxFactory;

Sanctum::actingAs(\App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail());

$ruta = sys_get_temp_dir().'/'.uniqid('nomina_', true).'.xlsx';
NominaXlsxFactory::crear($ruta, [
    NominaXlsxFactory::filaValida('12.345.678-5', 40_000),
    NominaXlsxFactory::filaValida('15.678.901-1', 35_000),
]);
$archivo = new UploadedFile($ruta, 'nomina.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
$id1 = (int) $seeder->post('/api/directorio/aportes/importaciones', [
    'periodo' => '2026-11',
    'perfil_codigo' => 'PERALILLO_RRHH_SYNTH',
    'perfil_version' => 1,
    'archivo' => $archivo,
])->assertCreated()->json('data.id');
$seeder->postJson("/api/directorio/aportes/importaciones/{$id1}/validar")->assertOk();
$seeder->postJson("/api/directorio/aportes/importaciones/{$id1}/confirmar", [
    'version_esperada' => 0,
], ['Idempotency-Key' => 'e2e-imp-conf'])->assertOk();

file_put_contents($root.'/database/.e2e_importacion_meta.json', json_encode([
    'periodo' => '2026-11',
    'importacion_vigente_id' => $id1,
    'version_vigente' => (int) $seeder->getJson('/api/directorio/aportes/periodos/2026-11')->json('data.periodo_version_vigente'),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "E2E_IMPORTACION_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";