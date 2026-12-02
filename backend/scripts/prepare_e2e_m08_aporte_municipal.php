<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$snapshot = $root.'/database/m08_aporte_municipal_e2e.sqlite';
$target = $root.'/database/database.sqlite';
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$snapshot);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $snapshot);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
$dir = Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE')['user'];
$dir->forceFill(['password' => Illuminate\Support\Facades\Hash::make('directorio123')])->save();
Tests\Support\M08EscenarioSynth::evidenciasM08();
Tests\Support\M08EscenarioSynth::comprobantesTransferenciaDemo();
Tests\Support\M08EscenarioSynth::padronCincuentaCuatroCompleto();

copy($snapshot, $target);
file_put_contents($root.'/database/.e2e_m08_aporte_municipal_meta.json', json_encode([
    'sqlite' => $target,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'anio_presupuestario' => Tests\Support\M08EscenarioSynth::ANIO_PRESUPUESTARIO,
    'fecha_corte' => Tests\Support\M08EscenarioSynth::FECHA_CORTE,
    'cantidad_socios' => Tests\Support\M08EscenarioSynth::CANTIDAD_PADRON_DEMO,
    'importe_esperado_clp' => 15_120_000,
    'valor_utm' => '70000',
    'mes_utm' => '2027-08',
    'documento_transferencia_1' => Tests\Support\M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_1,
    'documento_transferencia_2' => Tests\Support\M08EscenarioSynth::DOCUMENTO_TRANSFERENCIA_2,
    'total_recibido_esperado_clp' => 15_000_000,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

echo "E2E_M08_APORTE_MUNICIPAL_PREPARE_OK\n";