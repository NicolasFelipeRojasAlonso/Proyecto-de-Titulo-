<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sqlite = $root.'/database/m12_e2e_auditoria.sqlite';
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

Tests\Feature\Support\E2eM12AuditoriaApplicationSeeder::useApplication($app);
$meta = (new Tests\Feature\Support\E2eM12AuditoriaApplicationSeeder())->bootstrapForE2e();

file_put_contents(
    $root.'/database/.e2e_m12_auditoria_meta.json',
    json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M12_AUDITORIA_PREPARE_OK\n";
echo "sqlite={$sqlite}\n";