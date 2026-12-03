<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m01_invitacion_e2e.sqlite';
@unlink($sqlite);
putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
chdir($root);
passthru('php artisan migrate:fresh --force', $code);
if ($code !== 0) {
    exit($code);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);
$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
Illuminate\Support\Facades\Config::set('bienestar.m01.correo_sim_guardar_sello', true);
Illuminate\Support\Facades\Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);

file_put_contents($root.'/database/.e2e_m01_invitacion_meta.json', json_encode([
    'sqlite' => $sqlite,
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'invitado_email' => 'invitado.e2e@ejemplo.cl',
    'invitado_nombre' => 'Invitado E2E',
    'clave_activacion' => 'ActivaE2EClave9',
    'fecha_efectiva' => '2027-03-01',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
copy($sqlite, $root.'/database/database.sqlite');
echo "E2E_M01_INVITACION_PREPARE_OK\n";