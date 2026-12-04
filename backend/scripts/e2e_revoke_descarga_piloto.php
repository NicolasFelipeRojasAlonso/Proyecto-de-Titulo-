<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable($root);
$dotenv->safeLoad();

$sqlite = $root.'/database/m07_piloto_m11_e2e.sqlite';
$_ENV['DB_DATABASE'] = $sqlite;
putenv('DB_DATABASE='.$sqlite);

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Config::set('database.connections.sqlite.database', $sqlite);
Illuminate\Support\Facades\DB::purge('sqlite');
Illuminate\Support\Facades\DB::reconnect('sqlite');

$seeder = new Tests\Feature\Support\E2eM07PilotoM11ApplicationSeeder();
$seeder->revocarPermisoDescargaDescargador();
echo "E2E_M07_REVOKE_DESCARGA_OK\n";