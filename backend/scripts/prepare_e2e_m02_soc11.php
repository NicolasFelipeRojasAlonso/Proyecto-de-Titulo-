<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m02_soc11_e2e.sqlite';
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

foreach (['pedro.postulante@ejemplo.cl', 'maria.rechazo@ejemplo.cl'] as $email) {
    \App\Models\User::query()->where('email', $email)->update(['email_verified_at' => now('UTC')]);
}

file_put_contents($root.'/database/.e2e_m02_soc11_meta.json', json_encode([
    'sqlite' => $sqlite,
    'postulante_movil_email' => 'pedro.postulante@ejemplo.cl',
    'postulante_escritorio_email' => 'maria.rechazo@ejemplo.cl',
    'postulante_password' => 'socio123',
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'causal_rechazo' => 'Documentación incompleta para validar antigüedad',
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
copy($sqlite, $root.'/database/database.sqlite');
echo "E2E_M02_SOC11_PREPARE_OK\n";