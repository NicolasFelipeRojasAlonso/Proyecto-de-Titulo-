<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m03_vig10_legado_e2e.sqlite';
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
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$kernel->call('db:seed', ['--class' => Database\Seeders\DemoBienestarSeeder::class]);

$socio = App\Models\Socio::query()->whereHas('user', fn ($q) => $q->where('email', 'elena.vargas@ejemplo.cl'))->firstOrFail();
$ids = Tests\Support\M03LegadoSynth::sembrarDuplicadosLegado($socio);

Illuminate\Support\Facades\DB::table('beneficios_solicitudes')->insert([
    'folio' => 'BEN-VIG10-REF',
    'socio_id' => $socio->id,
    'carga_id' => $ids['carga_con_beneficio_id'],
    'beneficio_codigo' => 'FALLECIMIENTO_FAMILIAR',
    'estado' => 'BORRADOR',
    'revision' => 1,
    'fecha_evento' => '2026-01-01',
    'created_at' => now(),
    'updated_at' => now(),
]);

file_put_contents($root.'/database/.e2e_m03_vig10_legado_meta.json', json_encode([
    'sqlite' => $sqlite,
    'socio_id' => $socio->id,
    'ids_legado' => $ids,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

copy($sqlite, $root.'/database/database.sqlite');
echo "E2E_M03_VIG10_LEGADO_PREPARE_OK socio={$socio->id}\n";