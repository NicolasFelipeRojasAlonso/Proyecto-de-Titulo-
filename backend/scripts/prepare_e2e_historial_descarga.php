<?php

declare(strict_types=1);

/**
 * Crea database/aportes_e2e_historial_descarga.sqlite (2026-09 regularizado + sustitución IMP-09).
 */
$root = dirname(__DIR__);

$sqlite = $root.'/database/aportes_e2e_historial_descarga.sqlite';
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

if (empty($_ENV['APP_KEY'])) {
    fwrite(STDERR, "APP_KEY requerido en backend/.env\n");
    exit(1);
}

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$status = Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
if ($status !== 0) {
    fwrite(STDERR, Illuminate\Support\Facades\Artisan::output());
    exit(1);
}

Tests\Feature\Support\E2eHistorialDescargaApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eHistorialDescargaApplicationSeeder();
$seeder->bootstrapForE2e();
try {
    $meta = $seeder->sembrarSustitucionConHistorial();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n".$e->getTraceAsString()."\n");
    exit(1);
}

file_put_contents(
    $root.'/database/.e2e_historial_descarga_meta.json',
    json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_HISTORIAL_DESCARGA_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";
echo "version_regularizada={$meta['version_regularizada']}\n";
echo "sha256_original={$meta['sha256_original']}\n";
echo "sha256_vigente={$meta['sha256_vigente']}\n";