<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/aportes_e2e_comprobante.sqlite';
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
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);

Tests\Feature\Support\E2eOperacionesFinancierasApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eOperacionesFinancierasApplicationSeeder();
$seeder->bootstrapForE2e();
$meta = $seeder->sembrarPreAbono202609();

file_put_contents(
    $root.'/database/.e2e_comprobante_meta.json',
    json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_COMPROBANTE_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";
echo "periodo={$meta['periodo']} version_inicial={$meta['version_inicial']}\n";