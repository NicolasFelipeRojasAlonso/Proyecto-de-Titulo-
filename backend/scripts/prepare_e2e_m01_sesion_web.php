<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m01_sesion_web_e2e.sqlite';
@unlink($sqlite);

putenv('DB_CONNECTION=sqlite');
putenv("DB_DATABASE={$sqlite}");
putenv('APP_ENV=local');
putenv('M01_SESION_WEB=1');

chdir($root);
passthru('php artisan migrate:fresh --force', $code);
if ($code !== 0) {
    exit($code);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

Illuminate\Support\Facades\Config::set('bienestar.m01.sesion_web_habilitada', true);
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);

$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);
$kernel->call('db:seed', ['--class' => Database\Seeders\M11CatalogoSeeder::class]);

$politicaId = Tests\Support\M11EscenarioSynth::activarPoliticaVigente();
Tests\Support\M11EscenarioSynth::matrizSeguridadAdmin($politicaId);
Tests\Support\M11EscenarioSynth::ocuparCupo(1, 'directorio@peralillo.demo', 'ADMIN_COMITE');
Illuminate\Support\Facades\Config::set('bienestar.m01.correo_sim_guardar_sello', true);
Illuminate\Support\Facades\Config::set('bienestar.m01.correo_sim_purgar_sello_al_finalizar', false);
App\Models\User::query()->where('email', 'elena.vargas@ejemplo.cl')->update(['email_verified_at' => now('UTC')]);

$directorio = App\Models\User::query()->where('email', 'directorio@peralillo.demo')->firstOrFail();
$correoActivacionCp17 = 'activacion.cp17@ejemplo.cl';
app(App\Services\M01\M01ProvisionCuentaService::class)->crearInvitada(
    $correoActivacionCp17,
    'Activacion CP17',
    'PV-08-SYNTH',
    $directorio,
);
$tokenActivacionCp17 = app(App\Services\M01\M01CorreoSimService::class)->ultimoTokenParaDestinatario(
    $correoActivacionCp17,
    App\Services\M01\M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
);
if ($tokenActivacionCp17 === null) {
    fwrite(STDERR, "M01_PREPARE_ACTIVACION_CP17_TOKEN_MISS\n");
    exit(1);
}

$meta = [
    'sqlite' => $sqlite,
    'socio_email' => 'elena.vargas@ejemplo.cl',
    'socio_password' => 'socio123',
    'directorio_email' => 'directorio@peralillo.demo',
    'directorio_password' => 'directorio123',
    'activacion_cp17_email' => $correoActivacionCp17,
    'activacion_cp17_token' => $tokenActivacionCp17,
];

file_put_contents(
    $root.'/database/.e2e_m01_sesion_web_meta.json',
    json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
);

copy($sqlite, $root.'/database/database.sqlite');

echo "E2E_M01_SESION_WEB_PREPARE_OK\n";
echo 'meta='.$root.'/database/.e2e_m01_sesion_web_meta.json'.PHP_EOL;