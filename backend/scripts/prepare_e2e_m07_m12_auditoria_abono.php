<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m07_m12_auditoria_abono.sqlite';
if (file_exists($sqlite)) {
    unlink($sqlite);
}
touch($sqlite);

require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();
$_ENV['DB_DATABASE'] = $sqlite;
putenv('DB_DATABASE='.$sqlite);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

Tests\Feature\Support\E2eOperacionesFinancierasApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eOperacionesFinancierasApplicationSeeder();
$seeder->bootstrapForE2e();
$meta = $seeder->sembrarPreAbono202609();

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
foreach ([
    'aportes.periodo.consultar',
    'aportes.historial.consultar',
    'aportes.importacion.cargar',
    'aportes.importacion.validar',
    'aportes.importacion.confirmar',
] as $codigo) {
    Tests\Support\M11EscenarioSynth::concederRolPermiso($politicaId, 'ADMIN_COMITE', $codigo, 'GLOBAL');
}
Illuminate\Support\Facades\Config::set('bienestar.aportes.piloto_permisos_m11', true);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');

$meta['sqlite'] = $sqlite;
$meta['auditoria_email'] = 'directorio@peralillo.demo';
$meta['auditoria_password'] = 'directorio123';

file_put_contents($root.'/database/.e2e_m07_m12_auditoria_abono_meta.json', json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
echo "E2E_M07_M12_AUDITORIA_ABONO_PREPARE_OK\n";