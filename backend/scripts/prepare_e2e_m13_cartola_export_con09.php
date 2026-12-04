<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$target = $root.'/database/database.sqlite';
$snapshot = $root.'/database/m13_cartola_export_con09_e2e.sqlite';

if (file_exists($target)) {
    copy($target, $target.'.bak.'.date('YmdHis'));
}
if (file_exists($snapshot)) {
    unlink($snapshot);
}
touch($snapshot);

require $root.'/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$snapshot);
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $snapshot;
$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $snapshot;

if (empty($_ENV['APP_KEY'])) {
    fwrite(STDERR, "APP_KEY requerido en backend/.env\n");
    exit(1);
}

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $snapshot);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$status = Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
if ($status !== 0) {
    fwrite(STDERR, Illuminate\Support\Facades\Artisan::output());
    exit(1);
}

Illuminate\Support\Facades\Storage::fake('local');

Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder::useApplication($app);
$seeder = new Tests\Feature\Support\E2eHistorialCon09ApplicationSeeder();
$seeder->bootstrapForE2e();
try {
    $meta = $seeder->sembrarM13ExportCartolaCon09();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n".$e->getTraceAsString()."\n");
    exit(1);
}

$maria = App\Models\User::query()->where('email', 'maria.rechazo@ejemplo.cl')->first();
if ($maria === null || $maria->socio === null) {
    fwrite(STDERR, "María (S-02) debe tener socio vinculado tras la siembra.\n");
    exit(1);
}

copy($snapshot, $target);

file_put_contents(
    $root.'/database/.e2e_m13_cartola_export_con09_meta.json',
    json_encode(array_merge($meta, [
        'sqlite' => $target,
        'snapshot' => $snapshot,
        'db_verificado' => true,
    ]), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT),
);

echo "E2E_M13_CARTOLA_EXPORT_CON09_PREPARE_OK\n";
echo "database.sqlite={$target}\n";